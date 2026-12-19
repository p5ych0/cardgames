<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Table;

use DomainException;
use P5ych0\CardGames\Runtime\Clock;
use SensitiveParameter;

final readonly class TableSeating
{
    public function __construct(private TableRules $rules, private TableFunding $funding, private TableIds $ids,
        private Clock $clock, private ParticipationPolicy $policy, private TableAccess $access)
    {
    }

    public function join(Table $table, TableActor $actor, int $number, #[SensitiveParameter] ?string $token, ?int $buyIn = null): void
    {
        $table->requireWaiting();
        $this->access->requireJoin($table, $actor, $this->clock->now(), $token);
        $this->policy->require($actor, $table->config(), 'join');
        $seat = new Seat($number, $actor->playerId, $actor->displayName, $actor->controllerId,
            $this->ids->next('participation'), $table->config()->funding->choose($buyIn));
        // Validate occupancy before asking the funding adapter to move anything.
        $table->add($seat);
        $table->replace($this->funding->hold($table, $seat));
    }

    public function leave(Table $table, TableActor $actor): void
    {
        $seat = $table->seat($actor->playerId) ?? throw new DomainException('No seat belongs to this player.');
        $seat->requireController($actor);
        if ($table->match() !== null) {
            $table->replace($seat->departing());

            return;
        }
        $this->funding->release($seat, $seat->waitingExpiry($this->clock->now()) ?? 'left');
        $table->remove($seat);
    }

    public function ready(Table $table, TableActor $actor, bool $ready): void
    {
        $table->requireWaiting();
        $seat = $table->seat($actor->playerId) ?? throw new DomainException('No seat belongs to this player.');
        $seat->requireController($actor);
        if ($seat->waitingExpiry($this->clock->now()) !== null) {
            throw new DomainException('This waiting seat has expired. Leave and join again.');
        }
        if ($ready) {
            $this->policy->require($actor, $table->config(), 'ready');
            if ($seat->reservation === null) {
                $seat = $this->funding->hold($table, $seat);
            }
        }
        $table->replace($seat->confirmation($ready, $ready ? $table->config()->fingerprint() : null));
    }

    public function configure(Table $table, TableConfig $config): void
    {
        $table->requireWaiting();
        $config = $this->rules->normalize($config);
        $this->funding->requireAdapter($config);
        // A terms change must not erase a deadline and let an expired occupant renew.
        $this->expire($table);
        foreach ($table->seats() as $seat) {
            if ($seat->number > $config->capacity()) {
                throw new DomainException('The new capacity excludes an occupied seat.');
            }
        }
        foreach ($table->seats() as $seat) {
            $this->funding->release($seat, 'terms-changed');
            $amount = $config->funding->stackPolicy === 'fixed_stack' ? $config->funding->buyIn : $seat->buyIn;
            $deadline = $config->funding->mode === TableMode::ProfileReserved
                ? min($seat->confirmationUntil ?? PHP_INT_MAX, $this->clock->now() + $config->reservationSeconds) : null;
            $table->replace($seat->funding($amount, null, $deadline));
        }
        $table->configure($config);
    }

    public function disconnect(Table $table, TableActor $actor): void
    {
        $seat = $table->seat($actor->playerId) ?? throw new DomainException('No seat belongs to this player.');
        $seat->requireController($actor);
        $this->disconnectSeat($table, $seat);
    }

    public function disconnectParticipant(Table $table, TableActor $system, string $playerId): void
    {
        if (!$system->isSystem() || !in_array($table->status(), [TableStatus::Running, TableStatus::Paused], true)) {
            throw new DomainException('Only the system may disconnect an active participant.');
        }
        $seat = $table->seat($playerId) ?? throw new DomainException('This player is not participating.');
        if ($seat->disconnectedUntil !== null) {
            throw new DomainException('This participant is already disconnected.');
        }
        $this->disconnectSeat($table, $seat);
    }

    private function disconnectSeat(Table $table, Seat $seat): void
    {
        $table->replace($seat->connection($seat->controllerId, $this->clock->now() + $table->config()->disconnectSeconds));
        $table->match()?->resetReady($seat->playerId);
    }

    public function reconnect(Table $table, TableActor $actor): void
    {
        $seat = $table->seat($actor->playerId) ?? throw new DomainException('Only the verified seat owner may reconnect.');
        if ($this->expireWaitingSeat($table, $seat, $this->clock->now())) {
            return;
        }
        $table->replace($seat->connection($actor->controllerId, null));
        $table->match()?->resetReady($seat->playerId);
        if ($table->status() === TableStatus::Paused && array_filter($table->seats(),
            static fn (Seat $current): bool => $current->disconnectedUntil !== null) === []
        ) {
            $table->resume();
        }
    }

    public function expire(Table $table): void
    {
        $now = $this->clock->now();
        foreach ($table->seats() as $seat) {
            $this->expireWaitingSeat($table, $seat, $now);
        }
    }

    private function expireWaitingSeat(Table $table, Seat $seat, int $now): bool
    {
        if ($table->status() !== TableStatus::Waiting) {
            return false;
        }
        $reason = $seat->waitingExpiry($now);
        if ($reason === null) {
            return false;
        }
        $this->funding->release($seat, $reason);
        $table->remove($seat);

        return true;
    }

    public function close(Table $table): void
    {
        if ($table->match() === null && $table->status() === TableStatus::Waiting) {
            foreach ($table->seats() as $seat) {
                $this->funding->release($seat, $seat->waitingExpiry($this->clock->now()) ?? 'closed');
                $table->remove($seat);
            }
        }
        $table->close();
    }
}
