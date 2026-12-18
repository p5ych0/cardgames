<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Fixtures;

use P5ych0\CardGames\Game\GameResult;
use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Game\Score;
use P5ych0\CardGames\Game\ScoreValue;

/** These calculations belong entirely to this custom model. All stored values are half-points. */
final class ScoringRules
{
    public static function turn(array $turn, int $factor): int
    {
        return $turn['gain'] * $factor - 2 * $turn['penalty'];
    }

    public static function round(array $turns, int $factor): array
    {
        $scores = [];
        foreach ($turns as $turn) {
            $base = self::turn($turn, $factor);
            $bonus = $turn['gain'] >= 4 ? 3 : 0;
            $scores[$turn['actor']] = ['Base' => $base, 'Bonus' => $bonus, 'Total' => $base + $bonus];
        }

        return $scores;
    }

    public static function banked(GameSetup $setup, array $history): array
    {
        $totals = array_fill_keys(array_column($setup->players, 'id'), 0);
        foreach ($history as $round) {
            foreach ($round['scores'] as $actor => $score) {
                $totals[$actor] += $score['Total'];
            }
        }

        return $totals;
    }

    public static function finalScores(GameSetup $setup, array $history): array
    {
        $bonus = array_fill_keys(array_column($setup->players, 'id'), 5);
        foreach ($history as $round) {
            foreach ($round['turns'] as $turn) {
                if ($turn['penalty'] > 0) {
                    $bonus[$turn['actor']] = 0;
                }
            }
        }
        $scores = [];
        foreach (self::banked($setup, $history) as $actor => $total) {
            $scores[$actor] = ['Banked' => $total, 'FinalBonus' => $bonus[$actor], 'Total' => $total + $bonus[$actor]];
        }

        return $scores;
    }

    public static function result(array $final, array $lastRound): GameResult
    {
        $players = array_keys($final);
        usort($players, static fn (string $a, string $b): int => ($final[$a]['Total'] <=> $final[$b]['Total'])
            ?: ($lastRound[$a]['Total'] <=> $lastRound[$b]['Total']));
        [$first, $second] = $players;
        $tie = $final[$first]['Total'] === $final[$second]['Total'] && $lastRound[$first]['Total'] === $lastRound[$second]['Total'];

        return new GameResult(
            $tie ? 'shared-victory' : 'lowest-total-wins',
            'The model applied its final total and tie-break rule.',
            $tie ? $players : [$first],
            $tie ? [] : [$second],
            $tie ? [$players] : [[$first], [$second]]
        );
    }

    /** Provisional, settled-round and cumulative values coexist without being added together by the host. */
    public static function views(GameSetup $setup, int $round, array $turns, array $history, ?array $final): array
    {
        $scores = [];
        if (count($history) < $round) {
            foreach ($turns as $turn) {
                $scores[] = self::score($setup, $turn['actor'], 'turn', ['Provisional' => self::turn($turn, $setup->options['factor'])]);
            }
        }
        foreach ($history as $index => $settled) {
            foreach ($settled['scores'] as $actor => $components) {
                $scores[] = self::score($setup, $actor, 'round-' . ($index + 1), $components);
            }
        }
        foreach (self::banked($setup, $history) as $actor => $total) {
            $scores[] = self::score($setup, $actor, 'match', $final[$actor] ?? ['Banked' => $total]);
        }

        return $scores;
    }

    private static function score(GameSetup $setup, string $actor, string $scope, array $components): Score
    {
        return new Score(
            $actor,
            $setup->player($actor)->name,
            $scope,
            array_map(static fn (int $value): ScoreValue => new ScoreValue($value, 2), $components)
        );
    }
}
