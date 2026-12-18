<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\Holdem;

use DomainException;
use P5ych0\CardGames\Games\Common\State;

final class Pots
{
    /** Merge adjacent layers with the same contenders before splitting odd chips.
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
        $awards = array_fill_keys($order, 0);
        $pots = [];
        foreach (self::layers($contributions, array_keys($hands), $order) as $layer) {
            ['amount' => $amount, 'eligible' => $eligible, 'refund' => $refund] = $layer;
            if ($refund !== '') {
                $winners = [$refund];
            } else {
                $best = max(array_intersect_key($hands, array_flip($eligible)));
                $winners = array_values(array_filter($eligible, static fn (string $id): bool => $hands[$id] === $best));
            }
            $share = intdiv($amount, count($winners));
            $odd = $amount % count($winners);
            foreach ($winners as $index => $id) {
                $awards[$id] += $share + (int) ($index < $odd);
            }
            $pots[] = ['amount' => $amount, 'eligible' => $eligible, 'winners' => $winners, 'refund' => $refund !== ''];
        }

        return ['awards' => $awards, 'pots' => $pots];
    }

    private static function layers(array $contributions, array $live, array $order): array
    {
        $levels = array_values(array_unique(array_filter($contributions, static fn (int $amount): bool => $amount > 0)));
        sort($levels);
        $previous = 0;
        $layers = [];
        foreach ($levels as $level) {
            $contributors = array_keys(array_filter($contributions, static fn (int $amount): bool => $amount >= $level));
            $amount = ($level - $previous) * count($contributors);
            $eligible = array_values(array_intersect($order, $contributors, $live));
            $refund = count($contributors) === 1 ? $contributors[0] : '';
            if ($refund === '' && $eligible === []) {
                throw new DomainException('A contested pot has no eligible live hand.');
            }
            $last = array_key_last($layers);
            if ($last !== null && $refund === '' && $layers[$last]['refund'] === '' && $layers[$last]['eligible'] === $eligible) {
                $layers[$last]['amount'] += $amount;
            } else {
                $layers[] = ['amount' => $amount, 'eligible' => $eligible, 'refund' => $refund];
            }
            $previous = $level;
        }

        return $layers;
    }
}
