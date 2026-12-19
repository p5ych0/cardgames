<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Table;

use Closure;
use DomainException;
use InvalidArgumentException;
use P5ych0\CardGames\Runtime\Clock;
use P5ych0\CardGames\Runtime\SystemClock;

final readonly class TableService
{
    private TableFunding $funding;
    private TableSeating $seating;
    private TableCommands $commands;
    private TableAccess $access;
    private TableProjection $projection;

    /**
     * @param null|Closure(Table, TableActor):bool $canPrepare Host admission independent of seat capacity.
     * @param null|Closure(Table):bool $canStart Host admission check, repeated inside the start transaction.
     */
    public function __construct(private TableStore $store, private TableRules $rules,
        private Clock $clock = new SystemClock(), private TableIds $ids = new SecureTableIds(),
        ?ReservationPort $reservations = null, private ParticipationPolicy $policy = new LocalParticipationPolicy(),
        private ?Closure $canStart = null, private ?Closure $canPrepare = null)
    {
        $this->access = new TableAccess();
        $this->projection = new TableProjection($clock, $canStart, $canPrepare);
        $this->funding = new TableFunding($store->transaction(), $clock, $ids, $reservations);
        $this->seating = new TableSeating($rules, $this->funding, $ids, $clock, $policy, $this->access);
        $this->commands = new TableCommands($this->seating, new TableLifecycle($rules, $this->funding, $ids, $clock, $policy), $this->access);
    }

    public function create(TableActor $actor, TableConfig $config, ?string $id = null): TableView
    {
        if ($actor->isSystem()) {
            throw new DomainException('Tables require an authenticated owner.');
        }
        $config = $this->rules->normalize($config);
        $this->funding->requireAdapter($config);
        $this->policy->require($actor, $config, 'create');

        return $this->store->transaction()->run(function () use ($actor, $config, $id): TableView {
            $table = new Table($id ?? $this->ids->next('table'), $actor->playerId, $config);
            $this->store->insert($table);

            return $this->projection->view($table, $actor);
        });
    }

    public function view(string $id, TableActor $actor): TableView
    {
        $table = $this->store->find($id);
        $this->access->requireView($table, $actor, $this->clock->now());

        return $this->projection->view($table, $actor);
    }

    public function find(string $id, TableActor $actor): TableView
    {
        return $this->view($id, $actor);
    }

    /** @return list<TableView> */
    public function list(TableActor $actor, TableFilter $filter = new TableFilter()): array
    {
        $views = [];
        foreach ($this->tables() as $table) {
            if ($filter->accepts($table) && $this->access->visible($table, $actor, $this->clock->now())) {
                $seat = $table->seat($actor->playerId);
                if ($seat === null || $seat->controllerId === $actor->controllerId) {
                    $views[] = $this->projection->view($table, $actor);
                }
            }
        }

        return $views;
    }

    /** @return iterable<Table> */
    private function tables(): iterable
    {
        if ($this->store instanceof TableScan && !$this->store->transaction()->active()) {
            yield from $this->store->tables();

            return;
        }
        foreach ($this->store->ids() as $id) {
            yield $this->store->find($id);
        }
    }

    public function execute(TableCommand $command, TableActor $actor): TableView|SeatReleased
    {
        return $this->change($command->tableId, $command->expectedRevision, $actor,
            function (Table $table) use ($command, $actor): void {
                $admission = [TableOperation::Join, TableOperation::Ready, TableOperation::Unready, TableOperation::Start];
                if ($this->canPrepare !== null && in_array($command->operation, $admission, true)
                    && !($this->canPrepare)($table, $actor)) {
                    throw new DomainException('The host has suspended admission or preparation.');
                }
                if ($command->operation === TableOperation::Start && $this->canStart !== null && !($this->canStart)($table)) {
                    throw new DomainException('The current roster is no longer eligible to start.');
                }
                $this->commands->execute($table, $actor, $command);
            }, $command->operation);
    }

    /** The host checks admission under its own locks before withdrawing waiting seats. */
    public function releaseWaitingSeats(string $id, int $revision, TableActor $system, string ...$players): void
    {
        if (!$system->isSystem() || $players === []) {
            throw new DomainException('Only the system may release a nonempty set of waiting seats.');
        }
        $this->change($id, $revision, $system, function (Table $table) use ($players): void {
            $table->requireWaiting();
            $now = $this->clock->now();
            foreach ($players as $player) {
                $seat = $table->seat($player) ?? throw new DomainException('Unknown waiting seat.');
                $this->funding->release($seat, $seat->waitingExpiry($now) ?? 'access_lost');
                $table->remove($seat);
            }
        });
    }

    public function disconnectParticipant(string $id, int $revision, TableActor $system, string $playerId): TableView
    {
        return $this->change($id, $revision, $system, function (Table $table) use ($system, $playerId): void {
            $this->seating->disconnectParticipant($table, $system, $playerId);
        });
    }

    public function configure(string $id, int $revision, TableActor $actor, TableConfig $config): TableView
    {
        return $this->change($id, $revision, $actor, function (Table $table) use ($actor, $config): void {
            $this->access->requireOwner($table, $actor);
            $this->seating->configure($table, $config);
        });
    }

    public function invite(string $id, int $revision, TableActor $actor, string $recipient, int $expiresAt): InvitationGrant
    {
        if ($expiresAt <= $this->clock->now()) {
            throw new InvalidArgumentException('Invitations must expire in the future.');
        }
        $token = bin2hex(random_bytes(32));
        $invitation = new TableInvitation($this->ids->next('invite'), $recipient, hash('sha256', $token), $expiresAt);
        $view = $this->change($id, $revision, $actor, function (Table $table) use ($actor, $invitation): void {
            $this->access->requireOwner($table, $actor);
            $table->invite($invitation);
        });

        return new InvitationGrant($invitation->id, $token, $expiresAt, $view);
    }

    private function change(string $id, int $revision, TableActor $actor, Closure $operation, ?TableOperation $command = null): TableView|SeatReleased
    {
        return $this->store->transaction()->run(function () use ($id, $revision, $actor, $operation, $command): TableView|SeatReleased {
            $table = $this->store->find($id);
            if (!$actor->isSystem() && $command !== TableOperation::Reconnect) {
                $this->access->requireView($table, $actor, $this->clock->now());
            }
            if ($table->revision() !== $revision) {
                throw new DomainException('The table changed. Read the current revision.');
            }
            $this->funding->requireAdapter($table->config());
            if ($command === TableOperation::Expire && $actor->isSystem() && !$table->expiryDue($this->clock->now())) {
                return $this->projection->view($table, $actor);
            }
            $operation($table);
            $table->advance($revision);
            $this->store->save($table, $revision);
            if (!$actor->isSystem() && !$this->access->visible($table, $actor, $this->clock->now())) {
                return new SeatReleased($table->id, $table->revision());
            }

            return $this->projection->view($table, $actor);
        });
    }
}
