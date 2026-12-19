<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Table;

use DomainException;
use P5ych0\CardGames\Runtime\Clock;

final readonly class TableLifecycle
{
    private SettlementBuilder $settlements;

    public function __construct(private TableRules $rules, private TableFunding $funding, private TableIds $ids,
        private Clock $clock, private ParticipationPolicy $policy)
    {
        $this->settlements = new SettlementBuilder();
    }

    public function start(Table $table, TableActor $actor): void
    {
        $table->requireWaiting();
        if ($actor->playerId !== $table->ownerId && !($actor->isSystem() && $table->config()->startPolicy === StartPolicy::Unanimous)) {
            throw new DomainException('Only the owner or the configured unanimous-start system policy may start.');
        }
        $config = $table->config();
        if (!in_array(count($table->seats()), $config->allowedPlayers, true)) {
            throw new DomainException('This occupied roster cannot start the configured game.');
        }
        $registry = $this->rules->registry($config);
        $registry->validateSetup($config->profile, (new MatchRoster($table->seats()))->setup($config));
        $context = new MatchContext($table->id, $this->ids->next('match'), $this->ids->next('session'), $config->profile, $this->clock->now());
        foreach ($table->seats() as $seat) {
            $this->policy->require(TableActor::authenticated($seat->playerId, $seat->controllerId, $seat->displayName), $config, 'start');
            $table->replace($this->funding->activate($seat, $context, $config));
        }
        $house = $this->funding->house($table, $context);
        $roster = new MatchRoster($table->seats());
        $session = $registry->start($config->profile, $roster->setup($config));
        $table->begin(new TableMatch($context, $config, $roster, $session, $house));
        $this->completeIfTerminal($table);
    }

    public function act(Table $table, TableActor $actor, string $sessionId, int $revision, string $action, array $arguments): void
    {
        if ($table->status() !== TableStatus::Running) {
            throw new DomainException('The match is not accepting game commands.');
        }
        $seat = $table->seat($actor->playerId) ?? throw new DomainException('Only a seated participant can act.');
        $seat->requireController($actor);
        $this->policy->require($actor, $table->config(), 'act');
        $table->match()->act($seat->playerId, $sessionId, $revision, $action, $arguments);
        $this->completeIfTerminal($table);
    }

    public function completeIfTerminal(Table $table): void
    {
        if ($table->match()?->view(null)->status->isTerminal() === true && $table->status() !== TableStatus::Settling) {
            $table->finish($this->settlements->completed($table, $this->clock->now()));
        }
    }

    public function cancel(Table $table): void
    {
        if ($table->match() === null || $table->status() === TableStatus::Settling) {
            throw new DomainException('There is no cancellable match.');
        }
        if (!$table->match()->allowsCancellation($table->ownerId)) {
            throw new DomainException('A participating owner cannot interrupt protected play without a model policy.');
        }
        if ($table->match()->gameplayStarted()) {
            if ($table->match()->cancel()) {
                $this->completeIfTerminal($table);

                return;
            }
            if ($table->status() === TableStatus::Running) {
                $table->pause();
            }

            return;
        }
        $table->finish($this->settlements->cancelled($table, $this->clock->now()));
    }

    public function expire(Table $table): void
    {
        foreach ($table->seats() as $seat) {
            if ($table->status() !== TableStatus::Running) {
                return;
            }
            if (!$seat->disconnectExpired($this->clock->now())) {
                continue;
            }
            if (!$table->match()->timeout($seat->playerId, $seat->disconnectedUntil)) {
                $table->pause();
            }
            $this->completeIfTerminal($table);
        }
    }

    public function settle(Table $table): void
    {
        $plan = $table->settlement() ?? throw new DomainException('There is no pending match result.');
        $this->funding->settle($plan);
        $table->settled();
    }
}
