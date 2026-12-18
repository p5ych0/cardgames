<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Table;

use P5ych0\CardGames\Game\GameView;

/** Authorized projection. This value deliberately has no checkpoint or funding references. */
final readonly class TableView
{
    public function __construct(public string $id, public string $ownerId, public int $revision, public TableConfig $config,
        public TableStatus $status, public array $seats, public array $actions, public ?string $matchId,
        public ?string $sessionId, public ?int $sessionRevision, public array $mapping, public array $readyNext,
        public ?GameView $game, public array $history, public bool $draining)
    {
    }

    public function toArray(): array
    {
        return ['id' => $this->id, 'owner_id' => $this->ownerId, 'revision' => $this->revision, 'config' => $this->config->toArray(),
            'status' => $this->status->value, 'seats' => $this->seats, 'occupied' => count($this->seats),
            'free_seats' => $this->config->capacity() - count($this->seats), 'actions' => $this->actions,
            'match_id' => $this->matchId, 'session_id' => $this->sessionId, 'session_revision' => $this->sessionRevision,
            'mapping' => $this->mapping, 'ready_next' => $this->readyNext,
            'game' => $this->game === null ? null : (new GamePresentation())->describe($this->game),
            'history' => $this->history, 'draining' => $this->draining];
    }
}
