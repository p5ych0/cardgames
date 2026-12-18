<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Storage;

use Fiber;
use P5ych0\CardGames\Game\GameCommand;
use P5ych0\CardGames\Game\Session;
use P5ych0\CardGames\Storage\CheckpointBusy;
use P5ych0\CardGames\Storage\JsonSessionStore;
use P5ych0\CardGames\Tests\Support\FilesystemTestCase;

final class CoroutineStoreTest extends FilesystemTestCase
{
    public function testSuspendedWriterDoesNotBlockAnotherStoreInTheSameWorker(): void
    {
        $this->store->create('saved', $this->registry->start('trainer'));
        $writer = new Fiber(fn (): Session => $this->store->update('saved', static function (Session $session): void {
            Fiber::suspend();
            $session->act(new GameCommand('p1', 'deal', 0));
        }));
        $writer->start();
        $other = new JsonSessionStore($this->directory, $this->registry);
        try {
            $other->load('saved');
            self::fail('An uncommitted session was read.');
        } catch (CheckpointBusy) {
            self::assertTrue($writer->isSuspended());
        }
        $other->create('independent', $this->registry->start('trainer'));
        self::assertSame(0, $other->load('independent')->revision());
        $writer->resume();
        self::assertSame(1, $other->load('saved')->revision());
    }

    public function testPrivateLockCreationDoesNotChangeProcessUmask(): void
    {
        $before = umask();
        $this->store->create('saved', $this->registry->start('trainer'));
        self::assertSame($before, umask());
        self::assertSame(0600, fileperms($this->directory . '/.saved.lock') & 0777);
        self::assertSame([], glob($this->directory . '/.new-lock-*'));
    }
}
