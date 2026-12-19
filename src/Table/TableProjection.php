<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Table;

use P5ych0\CardGames\Game\GameView;
use P5ych0\CardGames\Game\RoundProgress;

final readonly class TableProjection
{
    public function view(Table $table, TableActor $actor): TableView
    {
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
                'display_name' => $current->displayName, 'buy_in' => $current->buyIn, 'ready' => $current->ready,
                'connected' => $current->disconnectedUntil === null,
                'leave_after' => $current->leaveAfter], $table->seats()), $this->actions($table, $actor, $game?->round),
            $match?->context->matchId, $match?->context->sessionId, $match?->revision(), $match?->roster->mapping() ?? [],
            $match?->readyPlayers() ?? [], $game, array_map(static fn (SettlementPlan $plan): array =>
                ['match_id' => $plan->match->matchId, 'profile' => $plan->match->profile, 'outcome' => $plan->outcome,
                    'completed_at' => $plan->completedAt], $table->history()), $table->draining());
    }

    private function actions(Table $table, TableActor $actor, ?RoundProgress $round): array
    {
        $seat = $table->seat($actor->playerId);
        $actions = [];
        if ($table->status() === TableStatus::Waiting && !$table->draining() && !$actor->isSystem()) {
            $actions = $seat === null ? (count($table->seats()) < $table->config()->capacity() ? ['join'] : []) : ['leave'];
            if ($seat !== null && $seat->disconnectedUntil === null) {
                $actions[] = $seat->ready ? 'unready' : 'ready';
            }
            if ($actor->playerId === $table->ownerId && $this->startable($table)) {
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

    private function startable(Table $table): bool
    {
        if (!in_array(count($table->seats()), $table->config()->allowedPlayers, true)) {
            return false;
        }

        return array_filter($table->seats(), static fn (Seat $seat): bool => !$seat->ready) === [];
    }
}
