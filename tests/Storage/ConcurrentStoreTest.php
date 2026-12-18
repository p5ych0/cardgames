<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Storage;

use P5ych0\CardGames\Game\Viewer;
use P5ych0\CardGames\Game\GameRegistry;
use P5ych0\CardGames\Storage\JsonSessionStore;
use P5ych0\CardGames\Tests\Support\CounterModule;
use P5ych0\CardGames\Tests\Support\FilesystemTestCase;

final class ConcurrentStoreTest extends FilesystemTestCase
{
    public function testConcurrentUpdatesDoNotLoseProgress(): void
    {
        $registry = new GameRegistry([new CounterModule()]);
        $store = new JsonSessionStore($this->directory, $registry);
        $store->create('counter', $registry->start('counter'));
        self::assertSame([0, 0, 0, 0], $this->workers('update', 4));
        self::assertSame(['Value: 12'], $store->load('counter')->view(new Viewer())->lines);
    }

    public function testConcurrentCreationHasExactlyOneWinner(): void
    {
        $statuses = $this->workers('create', 2);
        sort($statuses);
        self::assertSame([0, 3], $statuses);
        $store = new JsonSessionStore($this->directory, new GameRegistry([new CounterModule()]));
        self::assertSame(['Value: 0'], $store->load('counter')->view(new Viewer())->lines);
    }

    public function testConcurrentCommandsAgainstOneRevisionHaveExactlyOneWinner(): void
    {
        $registry = new GameRegistry([new CounterModule()]);
        $store = new JsonSessionStore($this->directory, $registry);
        $store->create('counter', $registry->start('counter'));
        $statuses = $this->workers('stale', 2);
        sort($statuses);
        self::assertSame([0, 3], $statuses);
        self::assertSame(['Value: 1'], $store->load('counter')->view(new Viewer())->lines);
        self::assertSame(1, $store->load('counter')->revision());
    }

    private function workers(string $operation, int $count): array
    {
        $workers = [];
        for ($index = 0; $index < $count; ++$index) {
            $process = proc_open(
                [PHP_BINARY, dirname(__DIR__) . '/Support/session-worker.php', $this->directory, $operation],
                [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['redirect', 1]],
                $pipes,
            );
            self::assertIsResource($process);
            $workers[] = [$process, $pipes[1]];
        }
        $statuses = [];
        foreach ($workers as [$process, $output]) {
            $text = stream_get_contents($output);
            fclose($output);
            $statuses[] = proc_close($process);
            self::assertSame('', $text);
        }

        return $statuses;
    }
}
