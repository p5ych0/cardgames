<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Game;

/** Optional model rule for an expired disconnect. The player uses the game-local identity. */
interface HandlesTimeout
{
    public function timeout(string $playerId, int $deadline): void;
}
