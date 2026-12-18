<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Game;

use InvalidArgumentException;

final readonly class ChipBalance
{
    public function __construct(public int $initial, public int $remaining)
    {
        if ($initial < 0 || $remaining < 0) {
            throw new InvalidArgumentException('Final balances cannot be negative.');
        }
    }
}
