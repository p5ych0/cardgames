<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tools;

use P5ych0\CardDeck\Shufflers\Hindu;
use P5ych0\CardDeck\Shufflers\ShuffleStrategy;
use P5ych0\CardGames\Runtime\RandomStream;
use P5ych0\CardGames\Runtime\ShuffleCatalog;
use P5ych0\CardGames\Runtime\StreamEngine;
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

        return ['series' => $rows, 'comparison' => [
            'uncut' => $this->compare($rows, 'uncut'),
            'cut' => $this->compare($rows, 'cut'),
        ]];
    }

    private function series(int $size, string $profile, int $seed, int $attempts): array
    {
        $random = RandomStream::seeded((string) $seed);
        $cut = RandomStream::seeded((string) ($seed + 1));
        $strategy = $this->strategy($profile, $random);
        $ordered = range(0, $size - 1);
        $uncut = ['suited' => 0, 'adjacent' => 0];
        $afterCut = $uncut;
        $start = hrtime(true);
        for ($attempt = 0; $attempt < $attempts; ++$attempt) {
            $shuffled = $strategy->shuffle($ordered);
            $this->measure($shuffled, $uncut);
            $offset = $cut->integer(4, $size - 4);
            $this->measure([...array_slice($shuffled, -$offset), ...array_slice($shuffled, 0, -$offset)], $afterCut);
        }

        return ['size' => $size, 'profile' => $profile, 'seed' => $seed, 'attempts' => $attempts,
            'uncut' => $uncut, 'cut' => $afterCut,
            'seconds' => (hrtime(true) - $start) / 1000000000];
    }

    private function measure(array $cards, array &$counts): void
    {
        $size = count($cards);
        $suitLength = intdiv($size, 4);
        $counts['suited'] += (int) (intdiv($cards[$size - 1], $suitLength) === intdiv($cards[$size - 3], $suitLength));
        for ($index = 1; $index < $size; ++$index) {
            $counts['adjacent'] += (int) ($cards[$index] === $cards[$index - 1] + 1);
        }
    }

    private function strategy(string $profile, RandomStream $random): ShuffleStrategy
    {
        return match ($profile) {
            'hindu-current' => new Hindu(new Randomizer(new StreamEngine($random)), 7),
            'hindu-candidate' => (new ShuffleCatalog())->create('hindu', 1, $random),
            'uniform' => (new ShuffleCatalog())->create('uniform', 1, $random),
        };
    }

    private function compare(array $rows, string $stage): array
    {
        $comparisons = [];
        foreach ([32, 36, 52] as $size) {
            $reference = ['suited_rate' => (intdiv($size, 4) - 1) / ($size - 1), 'mean_adjacent' => ($size - 1) / $size];
            $pooled = [];
            foreach (['uniform', 'hindu-current', 'hindu-candidate'] as $profile) {
                $series = array_filter($rows, static fn (array $row): bool => $row['size'] === $size && $row['profile'] === $profile);
                $count = array_sum(array_column($series, 'attempts'));
                $counts = array_column($series, $stage);
                $pooled[$profile] = ['suited_rate' => array_sum(array_column($counts, 'suited')) / $count,
                    'mean_adjacent' => array_sum(array_column($counts, 'adjacent')) / $count];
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
