<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\Common;

use InvalidArgumentException;
use P5ych0\CardGames\Game\GameSetup;

final class Seats
{
    public static function ids(GameSetup $setup): array
    {
        return array_column($setup->players, 'id');
    }

    public static function after(array $seats, string $seat): array
    {
        $index = array_search($seat, $seats, true);
        if ($index === false) {
            throw new InvalidArgumentException('Unknown seat.');
        }

        return [...array_slice($seats, $index + 1), ...array_slice($seats, 0, $index + 1)];
    }

    public static function next(array $seats, string $seat, array $eligible): string
    {
        foreach (self::after($seats, $seat) as $candidate) {
            if (in_array($candidate, $eligible, true)) {
                return $candidate;
            }
        }

        throw new InvalidArgumentException('No eligible seat.');
    }

    /** Card zones cannot collide with arbitrary user-supplied player identifiers. */
    public static function hand(string $seat): string
    {
        return 'hand-' . $seat;
    }

    public static function wallet(string $seat): string
    {
        return 'player-' . $seat;
    }
}
