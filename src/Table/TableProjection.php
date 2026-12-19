<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Table;

use Closure;
use P5ych0\CardGames\Game\GameView;
use P5ych0\CardGames\Game\RoundProgress;
use P5ych0\CardGames\Runtime\Clock;

final readonly class TableProjection
{
    /**
     * @param null|Closure(Table, TableActor):bool $canPrepare Host admission independent of seat capacity.
     * @param null|Closure(Table):bool $canStart External admission for a hosted roster.
     */
    public function __construct(private Clock $clock, private ?Closure $canStart = null, private ?Closure $canPrepare = null)
    {
    }

    public function view(Table $table, TableActor $actor): TableView
    {
        $now = $this->clock->now();
        $seat = $table->seat($actor->playerId);
        $match = $table->match();
        $game = $match?->view($seat?->playerId);
        $blocked = $table->status() !== TableStatus::Running || $seat?->disconnectedUntil !== null;
        if ($game !== null && ($blocked || (isset($game->actions['next']) && !$match->canAdvance()))) {
            $actions = $blocked ? [] : $game->actions;
            unset($actions['next']);
            $game = new GameView($game->title, $game->phase, $game->status, $game->lines, array_values($actions),
                $game->scores, $game->result, $game->structured, $game->round);
        }

        return new TableView($table->id, $table->ownerId, $table->revision(), $table->config(), $table->status(),
            array_map(static fn (Seat $current): array => ['number' => $current->number, 'player_id' => $current->playerId,
                'display_name' => $current->displayName, 'buy_in' => $current->buyIn,
                'ready' => $current->ready && ($match !== null || $current->waitingExpiry($now) === null),
                'connected' => $current->disconnectedUntil === null,
                'leave_after' => $current->leaveAfter], $table->seats()), $this->actions($table, $actor, $game?->round, $now),
            $match?->context->matchId, $match?->context->sessionId, $match?->revision(), $match?->roster->mapping() ?? [],
            $match?->readyPlayers() ?? [], $game, array_map(static fn (SettlementPlan $plan): array =>
                ['match_id' => $plan->match->matchId, 'profile' => $plan->match->profile, 'outcome' => $plan->outcome,
                    'completed_at' => $plan->completedAt], $table->history()), $table->draining());
    }

    private function actions(Table $table, TableActor $actor, ?RoundProgress $round, int $now): array
    {
        $seat = $table->seat($actor->playerId);
        $actions = [];
        if ($table->status() === TableStatus::Waiting && !$table->draining() && !$actor->isSystem()) {
            $admitted = $this->canPrepare === null || ($this->canPrepare)($table, $actor);
            if ($admitted && $seat === null && count($table->seats()) < $table->config()->capacity()) {
                $actions[] = 'join';
            }
            if ($seat !== null && $seat->disconnectedUntil === null) {
                $actions[] = 'leave';
                if ($admitted && $seat->waitingExpiry($now) === null && $table->config()->funding->accepts($seat->buyIn)) {
                    $actions[] = $seat->ready ? 'unready' : 'ready';
                }
            }
            if ($admitted && $actor->playerId === $table->ownerId && $this->startable($table, $now)) {
                $actions[] = 'start';
            }
        }
        if ($seat !== null && $seat->disconnectedUntil === null && $table->status() === TableStatus::Running) {
            $actions[] = 'leave';
            if ($round?->requiresReady === true && in_array($table->match()->roster->local($seat->playerId), $round->nextPlayers, true)) {
                $actions[] = 'ready-next';
            }
        }
        if ($actor->playerId === $table->ownerId && $table->status() !== TableStatus::Closed) {
            $actions[] = 'close';
            if (in_array($table->status(), [TableStatus::Running, TableStatus::Paused], true)
                && $table->match()->allowsCancellation($table->ownerId)
            ) {
                $actions[] = 'cancel';
            }
        }

        return $actions;
    }

    private function startable(Table $table, int $now): bool
    {
        if (!in_array(count($table->seats()), $table->config()->allowedPlayers, true)) {
            return false;
        }

        foreach ($table->seats() as $seat) {
            if (!$seat->ready || $seat->waitingExpiry($now) !== null || !$table->config()->funding->accepts($seat->buyIn)) {
                return false;
            }
        }

        return $this->canStart === null || ($this->canStart)($table);
    }
}
