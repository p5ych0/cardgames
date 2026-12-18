<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Table;

use InvalidArgumentException;
use P5ych0\CardGames\Support\Validate;

final readonly class MatchContext
{
    public function __construct(
        public string $tableId,
        public string $matchId,
        public string $sessionId,
        public string $profile,
        public int $startedAt,
    ) {
        foreach ([$tableId, $matchId, $sessionId] as $id) {
            Identifiers::require($id);
        }
        Validate::id($profile);
        if (count(array_unique([$tableId, $matchId, $sessionId])) !== 3 || $startedAt < 1) {
            throw new InvalidArgumentException('Tables, matches and sessions require distinct IDs and a start timestamp.');
        }
    }

    public function toArray(): array
    {
        return ['table_id' => $this->tableId, 'match_id' => $this->matchId, 'session_id' => $this->sessionId,
            'profile' => $this->profile, 'started_at' => $this->startedAt];
    }
}
