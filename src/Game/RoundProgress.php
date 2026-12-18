<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Game;

use InvalidArgumentException;
use P5ych0\CardGames\Support\Validate;

final readonly class RoundProgress
{
    public function __construct(public int $number, public array $nextPlayers = [], public bool $requiresReady = false)
    {
        Validate::ids($nextPlayers);
        if ($number < 1 || ($requiresReady && $nextPlayers === [])) {
            throw new InvalidArgumentException('Invalid round progress or next-hand readiness roster.');
        }
    }
}
