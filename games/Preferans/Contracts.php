<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\Preferans;

use InvalidArgumentException;

final class Contracts
{
    public static function all(): array
    {
        $contracts = [];
        for ($level = 6; $level <= 10; ++$level) {
            foreach (['S' => 'spades', 'C' => 'clubs', 'D' => 'diamonds', 'H' => 'hearts', 'N' => 'no trump'] as $suit => $name) {
                $contracts[$level . $suit] = $level . ' tricks, ' . $name;
            }
            if ($level === 8) {
                $contracts['misere'] = 'Misere: take no tricks';
            }
        }

        return $contracts;
    }

    public static function index(string $contract): int
    {
        $index = array_search($contract, array_keys(self::all()), true);

        return $index === false ? throw new InvalidArgumentException('Unknown Preferans contract.') : $index;
    }

    public static function level(string $contract): int
    {
        return $contract === 'misere' || $contract === 'raspasy' ? 0 : (int) $contract;
    }

    public static function cost(string $contract): int
    {
        return $contract === 'misere' ? 10 : 2 * (self::level($contract) - 5);
    }

    public static function quota(string $contract): int
    {
        return match (self::level($contract)) {
            6 => 4, 7 => 2, 8, 9, 10 => 1, default => 0,
        };
    }

    public static function trump(string $contract): string
    {
        $last = substr($contract, -1);

        return in_array($last, ['S', 'C', 'D', 'H'], true) ? $last : '';
    }
}
