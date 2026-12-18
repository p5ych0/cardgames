<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tools;

use P5ych0\CardDeck\Shufflers\Hindu;
use P5ych0\CardDeck\Shufflers\ShuffleStrategy;
use P5ych0\CardGames\Runtime\RandomStream;
use P5ych0\CardGames\Runtime\StreamEngine;
use P5ych0\CardGames\Runtime\StreamShuffle;
use Random\Randomizer;

final class ShuffleBenchmark
{
    public function run(int $attempts = 25000): array
    {
        $rows = [];
        foreach ([32, 36, 52] as $size) {
            foreach (['uniform', 'hindu-current', 'hindu-candidate'] as $profile) {
                foreach ([20261218, 20261220, 20261222] as $seed) {
                    $rows[] = $this->series($size, $profile, $seed, $attempts);
                }
            }
        }

        return ['series' => $rows, 'comparison' => $this->compare($rows)];
    }

    private function series(int $size, string $profile, int $seed, int $attempts): array
    {
        $random = RandomStream::seeded((string) $seed);
        $cut = RandomStream::seeded((string) ($seed + 1));
        $strategy = $this->strategy($profile, $random);
        $ordered = range(0, $size - 1);
        $suited = 0;
        $adjacent = 0;
        $start = hrtime(true);
        for ($attempt = 0; $attempt < $attempts; ++$attempt) {
            $shuffled = $strategy->shuffle($ordered);
            $offset = $cut->integer(4, $size - 4);
            $shuffled = [...array_slice($shuffled, -$offset), ...array_slice($shuffled, 0, -$offset)];
            $suited += (int) (intdiv($shuffled[$size - 1], intdiv($size, 4)) === intdiv($shuffled[$size - 3], intdiv($size, 4)));
            for ($index = 1; $index < $size; ++$index) {
                $adjacent += (int) ($shuffled[$index] === $shuffled[$index - 1] + 1);
            }
        }

        return ['size' => $size, 'profile' => $profile, 'seed' => $seed, 'attempts' => $attempts,
            'suited' => $suited, 'suited_rate' => $suited / $attempts,
            'adjacent' => $adjacent, 'mean_adjacent' => $adjacent / $attempts,
            'seconds' => (hrtime(true) - $start) / 1000000000];
    }

    private function strategy(string $profile, RandomStream $random): ShuffleStrategy
    {
        $randomizer = new Randomizer(new StreamEngine($random));

        return match ($profile) {
            'hindu-current' => new Hindu($randomizer, 7),
            'hindu-candidate' => new Hindu($randomizer, 35, 1, 12),
            default => new StreamShuffle($random),
        };
    }

    private function compare(array $rows): array
    {
        $comparisons = [];
        foreach ([32, 36, 52] as $size) {
            $reference = ['suited_rate' => (intdiv($size, 4) - 1) / ($size - 1), 'mean_adjacent' => ($size - 1) / $size];
            $pooled = [];
            foreach (['uniform', 'hindu-current', 'hindu-candidate'] as $profile) {
                $series = array_filter($rows, static fn (array $row): bool => $row['size'] === $size && $row['profile'] === $profile);
                $count = array_sum(array_column($series, 'attempts'));
                $pooled[$profile] = ['suited_rate' => array_sum(array_column($series, 'suited')) / $count,
                    'mean_adjacent' => array_sum(array_column($series, 'adjacent')) / $count];
            }
            $improved = true;
            foreach ($reference as $metric => $value) {
                $improved = $improved && abs($pooled['hindu-candidate'][$metric] - $value) < abs($pooled['hindu-current'][$metric] - $value);
            }
            $comparisons[$size] = ['reference' => $reference, 'pooled' => $pooled, 'both_improved' => $improved];
        }

        return $comparisons;
    }
}
