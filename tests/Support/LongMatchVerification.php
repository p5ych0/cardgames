<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Support;

use P5ych0\CardGames\Game\Session;
use P5ych0\CardGames\Game\Viewer;
use RuntimeException;

final class LongMatchVerification
{
    public function verify(Session $game): array
    {
        $state = $game->snapshot()['state']['state'];
        $pool = ['p1' => 0, 'p2' => 0, 'p3' => 0];
        $mountain = $pool;
        foreach ($state['history'] as $record) {
            $this->require($record['contract'] === 'raspasy');
            foreach ($pool as $id => $unused) {
                $pool[$id] += (int) ($record['tricks'][$id] === 0);
                $mountain[$id] += $record['tricks'][$id] - min($record['tricks']);
            }
        }
        $this->require($state['ledger'] === ['pool' => $pool, 'mountain' => $mountain,
            'whists' => array_fill_keys(array_keys($pool), array_fill_keys(array_keys($pool), 0)),
            'raspasy_streak' => count($state['history'])]);
        $adjusted = [];
        foreach ($pool as $id => $points) {
            $adjusted[$id] = $mountain[$id] + 500 - $points;
        }
        $totals = [];
        foreach ($game->view(new Viewer())->scores as $score) {
            if ($score->scope === 'match') {
                $value = $score->components['settlement'];
                $this->require($value->numerator === 10 * (array_sum($adjusted) - 3 * $adjusted[$score->subject]) && $value->denominator === 3);
                $totals[$score->subject] = [$value->numerator, $value->denominator];
            }
        }
        $this->require(array_sum(array_column($totals, 0)) === 0);
        foreach ([null, 'p1', 'p2', 'p3'] as $id) {
            $view = $game->view(new Viewer($id));
            $this->require($view->status->isTerminal() && $view->actions === []);
        }

        return $totals;
    }

    private function require(bool $condition): void
    {
        if (!$condition) {
            throw new RuntimeException('Long-match independent scoring or terminal-action check failed.');
        }
    }
}
