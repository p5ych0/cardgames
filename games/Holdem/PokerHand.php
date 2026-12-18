<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\Holdem;

use InvalidArgumentException;
use Generator;
use P5ych0\CardGames\Games\Common\Cards;

final class PokerHand
{
    private const array NAMES = ['High card', 'One pair', 'Two pair', 'Three of a kind', 'Straight', 'Flush', 'Full house', 'Four of a kind', 'Straight flush'];

    /** @param list<string> $cards
     * @return list<int> Fixed-width lexicographic strength, including every kicker.
     */
    public static function best(array $cards): array
    {
        if (!array_is_list($cards) || count($cards) < 5 || count($cards) > 7) {
            throw new InvalidArgumentException('Evaluate five to seven distinct standard cards.');
        }
        foreach ($cards as $card) {
            if (!is_string($card) || preg_match('/\A[SHDC][2-9+JQKA]\z/', $card) !== 1) {
                throw new InvalidArgumentException('Invalid poker card.');
            }
        }
        if (count(array_unique($cards)) !== count($cards)) {
            throw new InvalidArgumentException('Poker cards must be distinct.');
        }
        $best = [];
        foreach (self::combinations($cards) as $hand) {
            $rank = self::five($hand);
            if ($best === [] || $rank > $best) {
                $best = $rank;
            }
        }

        return $best;
    }

    /** @return Generator<int, list<string>> */
    private static function combinations(array $cards, array $chosen = [], int $start = 0): Generator
    {
        $remaining = 5 - count($chosen);
        if ($remaining === 0) {
            yield $chosen;

            return;
        }
        for ($index = $start; $index <= count($cards) - $remaining; ++$index) {
            yield from self::combinations($cards, [...$chosen, $cards[$index]], $index + 1);
        }
    }

    public static function label(array $rank): string
    {
        return self::NAMES[$rank[0]] ?? throw new InvalidArgumentException('Invalid hand category.');
    }

    private static function five(array $cards): array
    {
        $ranks = array_map(Cards::rank(...), $cards);
        rsort($ranks);
        $flush = count(array_unique(array_map(Cards::suit(...), $cards))) === 1;
        $unique = array_values(array_unique($ranks));
        $straight = count($unique) === 5 && $unique[0] - $unique[4] === 4 ? $unique[0] : 0;
        if ($unique === [14, 5, 4, 3, 2]) {
            $straight = 5;
        }
        $counts = array_count_values($ranks);
        $groups = array_keys($counts);
        usort($groups, static fn (int $a, int $b): int => ($counts[$b] <=> $counts[$a]) ?: ($b <=> $a));
        $pattern = array_map(static fn (int $rank): int => $counts[$rank], $groups);
        $value = match (true) {
            $flush && $straight > 0 => [8, $straight],
            $pattern === [4, 1] => [7, ...$groups],
            $pattern === [3, 2] => [6, ...$groups],
            $flush => [5, ...$ranks],
            $straight > 0 => [4, $straight],
            $pattern === [3, 1, 1] => [3, ...$groups],
            $pattern === [2, 2, 1] => [2, ...$groups],
            $pattern === [2, 1, 1, 1] => [1, ...$groups],
            default => [0, ...$ranks],
        };

        return array_pad($value, 6, 0);
    }
}
