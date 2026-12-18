<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\Holdem;

use DomainException;
use P5ych0\CardGames\Games\Common\State;

final class Pots
{
    /** Split each contribution layer separately; the order starts left of the button.
     * @param array<string, int> $contributions
     * @param array<string, list<int>> $hands Live hand strengths only.
     * @param list<string> $order Odd-chip priority.
     */
    public static function settle(array $contributions, array $hands, array $order): array
    {
        State::integers($contributions, $order, 0, 1000000000);
        State::require($hands !== [] && array_diff_key($hands, $contributions) === []);
        foreach ($hands as $hand) {
            State::require(is_array($hand) && array_is_list($hand) && count($hand) === 6);
            foreach ($hand as $value) {
                State::integer($value, 0, 14);
            }
        }
        $levels = array_values(array_unique(array_filter($contributions, static fn (int $n): bool => $n > 0)));
        sort($levels);
        $previous = 0;
        $awards = array_fill_keys($order, 0);
        $pots = [];
        foreach ($levels as $level) {
            $contributors = array_keys(array_filter($contributions, static fn (int $n): bool => $n >= $level));
            $amount = ($level - $previous) * count($contributors);
            $eligible = array_values(array_intersect($order, $contributors, array_keys($hands)));
            $refund = count($contributors) === 1;
            if ($refund) {
                $winners = $contributors;
            } else {
                if ($eligible === []) {
                    throw new DomainException('A contested pot has no eligible live hand.');
                }
                $best = max(array_intersect_key($hands, array_flip($eligible)));
                $winners = array_values(array_filter($eligible, static fn (string $id): bool => $hands[$id] === $best));
            }
            $share = intdiv($amount, count($winners));
            $odd = $amount % count($winners);
            foreach ($winners as $index => $id) {
                $awards[$id] += $share + (int) ($index < $odd);
            }
            $pots[] = ['amount' => $amount, 'eligible' => $eligible, 'winners' => $winners, 'refund' => $refund];
            $previous = $level;
        }

        return ['awards' => $awards, 'pots' => $pots];
    }
}
