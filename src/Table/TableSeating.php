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
        $this->funding->release($seat, 'left');
        $table->remove($seat);
    }

    public function ready(Table $table, TableActor $actor, bool $ready): void
    {
        $table->requireWaiting();
        $seat = $table->seat($actor->playerId) ?? throw new DomainException('No seat belongs to this player.');
        $seat->requireController($actor);
        if ($ready) {
            $this->policy->require($actor, $table->config(), 'ready');
            if ($seat->reservation !== null && $seat->reservation->request->expiresAt <= $this->clock->now()) {
                $this->funding->release($seat, 'expired');
                $seat = $seat->funding($seat->buyIn, null);
            }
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
        foreach ($table->seats() as $seat) {
            if ($seat->number > $config->capacity()) {
                throw new DomainException('The new capacity excludes an occupied seat.');
            }
        }
        foreach ($table->seats() as $seat) {
            $this->funding->release($seat, 'terms-changed');
            $amount = $config->funding->stackPolicy === 'fixed_stack' ? $config->funding->buyIn : $seat->buyIn;
            $table->replace($seat->funding($amount, null));
        }
        $table->configure($config);
    }

    public function disconnect(Table $table, TableActor $actor): void
    {
        $seat = $table->seat($actor->playerId) ?? throw new DomainException('No seat belongs to this player.');
        $seat->requireController($actor);
        $table->replace($seat->connection($seat->controllerId, $this->clock->now() + $table->config()->disconnectSeconds));
        $table->match()?->resetReady($seat->playerId);
    }

    public function reconnect(Table $table, TableActor $actor): void
    {
        $seat = $table->seat($actor->playerId) ?? throw new DomainException('Only the verified seat owner may reconnect.');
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
        foreach ($table->seats() as $seat) {
            $disconnect = $seat->disconnectedUntil !== null && $seat->disconnectedUntil <= $this->clock->now();
            $hold = $seat->reservation !== null && $seat->reservation->matchId === null
                && $seat->reservation->request->expiresAt <= $this->clock->now();
            if ($table->match() === null && ($disconnect || $hold)) {
                $this->funding->release($seat, 'expired');
                $table->remove($seat);
            }
        }
    }

    public function close(Table $table): void
    {
        if ($table->match() === null && $table->status() === TableStatus::Waiting) {
            foreach ($table->seats() as $seat) {
                $this->funding->release($seat, 'closed');
                $table->remove($seat);
            }
        }
        $table->close();
    }
}
