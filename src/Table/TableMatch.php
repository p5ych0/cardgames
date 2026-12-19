<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Table;

use DomainException;
use InvalidArgumentException;
use P5ych0\CardGames\Game\GameCommand;
use P5ych0\CardGames\Game\GameSettlement;
use P5ych0\CardGames\Game\GameView;
use P5ych0\CardGames\Game\Session;
use P5ych0\CardGames\Game\Viewer;
use P5ych0\CardGames\Support\ScalarData;

final class TableMatch
{
    public function __construct(
        public readonly MatchContext $context,
        public readonly TableConfig $config,
        public readonly MatchRoster $roster,
        private Session $session,
        public readonly ?PlayReservation $houseReservation = null,
        private array $readyNext = [],
        private array $timeouts = [],
    ) {
        if ($session->gameId !== $config->profile || $context->profile !== $config->profile
            || $session->setup->toArray() !== $roster->setup($config)->toArray()
        ) {
            throw new InvalidArgumentException('The session and frozen match roster disagree.');
        }
        $this->timeouts = ScalarData::copy($timeouts);
        $this->readyNext = ScalarData::copy($readyNext);
        foreach ($this->timeouts as $local => $deadline) {
            $session->setup->player($local);
            if (!is_int($deadline) || $deadline < 1) {
                throw new InvalidArgumentException('Invalid processed timeout deadline.');
            }
        }
        $round = $session->view(new Viewer())->round;
        foreach ($this->readyNext as $local => $number) {
            if ($round?->requiresReady !== true || !in_array($local, $round->nextPlayers, true) || $number !== $round->number) {
                throw new InvalidArgumentException('Stale or ineligible next-round consent.');
            }
        }
    }

    public function revision(): int
    {
        return $this->session->revision();
    }

    public function view(?string $playerId): GameView
    {
        return $this->session->view(new Viewer($playerId === null ? null : $this->roster->local($playerId)));
    }

    public function readyForNext(string $playerId, int $number): void
    {
        $local = $this->roster->local($playerId);
        $round = $this->session->view(new Viewer($local))->round;
        if ($round?->requiresReady !== true || $round->number !== $number || !in_array($local, $round->nextPlayers, true)) {
            throw new DomainException('This player cannot confirm that next round.');
        }
        $this->readyNext[$local] = $number;
    }

    public function resetReady(string $playerId): void
    {
        $local = $this->roster->local($playerId);
        unset($this->readyNext[$local], $this->timeouts[$local]);
    }

    public function canAdvance(): bool
    {
        $round = $this->session->view(new Viewer())->round;
        if ($round?->requiresReady !== true) {
            return true;
        }
        foreach ($round->nextPlayers as $local) {
            if (($this->readyNext[$local] ?? null) !== $round->number) {
                return false;
            }
        }

        return true;
    }

    public function act(string $playerId, string $sessionId, int $revision, string $action, array $arguments): void
    {
        if ($sessionId !== $this->context->sessionId || ($action === 'next' && !$this->canAdvance())) {
            throw new DomainException('Wrong session or next-round consent is incomplete.');
        }
        $before = $this->session->view(new Viewer())->round;
        $this->session->act(new GameCommand($this->roster->local($playerId), $action, $revision, $arguments));
        $after = $this->session->view(new Viewer())->round;
        if ($before?->number !== $after?->number || $before?->requiresReady !== $after?->requiresReady) {
            $this->readyNext = [];
        }
    }

    public function timeoutProcessed(string $playerId, int $deadline): bool
    {
        return ($this->timeouts[$this->roster->local($playerId)] ?? null) === $deadline;
    }

    public function timeout(string $playerId, int $deadline): bool
    {
        if ($this->timeoutProcessed($playerId, $deadline)) {
            return true;
        }
        $local = $this->roster->local($playerId);
        if (!$this->session->timeout($local, $deadline)) {
            return false;
        }
        $this->timeouts[$local] = $deadline;
        $this->readyNext = [];

        return true;
    }

    public function allowsCancellation(string $ownerId): bool
    {
        return !$this->config->protectedPlay()
            || !in_array($ownerId, array_column($this->roster->seats, 'playerId'), true)
            || $this->session->supportsCancellation()
            || !$this->gameplayStarted();
    }

    public function cancel(): bool
    {
        if (!$this->session->cancel()) {
            return false;
        }
        $this->readyNext = [];

        return true;
    }

    public function gameplayStarted(): bool
    {
        return !$this->session->canRefundOriginalContributions();
    }

    public function settlement(): GameSettlement
    {
        return $this->session->settlement();
    }

    /** Private persistence: never return this in a table projection. */
    public function toArray(): array
    {
        return ['context' => $this->context->toArray(), 'config' => $this->config->toArray(),
            'seats' => array_map(static fn (Seat $seat): array => $seat->toArray(), $this->roster->seats),
            'session' => $this->session->snapshot(), 'ready_next' => $this->readyNext, 'timeouts' => $this->timeouts,
            'house_reservation' => $this->houseReservation === null ? null :
                ['request' => $this->houseReservation->request->toArray(), 'match_id' => $this->houseReservation->matchId]];
    }

    public function readyPlayers(): array
    {
        return array_keys($this->readyNext);
    }
}
