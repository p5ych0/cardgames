<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Support;

use Closure;
use P5ych0\CardGames\Game\GameRegistry;
use P5ych0\CardGames\Game\Session;
use P5ych0\CardGames\Game\Viewer;
use P5ych0\CardGames\Storage\JsonSessionStore;
use P5ych0\CardGames\Tests\Games\Preferans\PreferansScenario;

final readonly class HistoryBenchmark
{
    public function __construct(private GameRegistry $registry, private string $directory)
    {
    }

    public function measure(array $samples, int $iterations = 20): array
    {
        $result = [];
        foreach ($samples as $hand => $snapshot) {
            $session = $this->registry->restore($snapshot);
            $times = ['restore_ms' => [], 'act_ms' => [], 'view_1_ms' => [], 'view_9_ms' => [],
                'exclusive_update_1_ms' => [], 'exclusive_update_9_ms' => [], 'lock_held_1_ms' => [], 'lock_held_9_ms' => []];
            for ($index = 0; $index < $iterations; ++$index) {
                $times['restore_ms'][] = $this->time(fn (): Session => $this->registry->restore($snapshot));
                $copy = $this->registry->restore($snapshot);
                $times['act_ms'][] = $this->time(static fn (): mixed => PreferansScenario::step($copy, 'raspasy'));
                foreach ([1, 9] as $count) {
                    $times['view_' . $count . '_ms'][] = $this->time(fn (): mixed => $this->views($session, $count));
                    $transaction = $this->transaction($snapshot, $count, $hand . '-' . $index);
                    $times['exclusive_update_' . $count . '_ms'][] = $transaction['duration'];
                    $times['lock_held_' . $count . '_ms'][] = $transaction['lock_held'];
                }
            }
            $result[$hand] = array_map($this->percentiles(...), $times);
        }

        return ['iterations' => $iterations, 'samples' => $result, 'peak_bytes' => memory_get_peak_usage(true),
            'exclusive_update_includes' => 'lock acquisition, full restore, final command, recipient views, validation and atomic write'];
    }

    private function transaction(array $snapshot, int $recipients, string $name): array
    {
        $store = new JsonSessionStore($this->directory, $this->registry);
        $name = 'metric-' . $recipients . '-' . $name;
        $store->create($name, $this->registry->restore($snapshot));
        $time = $this->time(fn (): Session => $store->update($name, function (Session $session) use ($recipients): void {
            PreferansScenario::step($session, 'raspasy');
            $this->views($session, $recipients);
        }));
        unlink($this->directory . '/' . $name . '.json');
        unlink($this->directory . '/.' . $name . '.lock');

        return ['duration' => $time, 'lock_held' => $store->lastLockNanoseconds() / 1000000];
    }

    private function views(Session $session, int $recipients): void
    {
        for ($index = 0; $index < $recipients; ++$index) {
            $session->view(new Viewer($index < 3 ? 'p' . ($index + 1) : null));
        }
    }

    private function time(Closure $operation): float
    {
        $start = hrtime(true);
        $operation();

        return (hrtime(true) - $start) / 1000000;
    }

    private function percentiles(array $values): array
    {
        sort($values);

        return ['p50' => $values[(int) ceil(count($values) * 0.5) - 1],
            'p95' => $values[(int) ceil(count($values) * 0.95) - 1]];
    }
}
