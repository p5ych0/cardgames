<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Table;

use DomainException;
use Fiber;
use P5ych0\CardGames\Table\MemoryTransaction;
use P5ych0\CardGames\Tests\Support\MemoryCounter;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class MemoryTransactionTest extends TestCase
{
    public function testNestedServicesCannotCommitTheirCallersChanges(): void
    {
        $transaction = new MemoryTransaction();
        $first = new MemoryCounter();
        $second = new MemoryCounter();
        $transaction->enlist($first);
        $transaction->enlist($second);
        try {
            $transaction->run(static function () use ($transaction, $first, $second): void {
                $first->increment();
                $transaction->run($second->increment(...));
                throw new RuntimeException('Fail before the outer commit.');
            });
            self::fail('Outer failure committed.');
        } catch (RuntimeException) {
            self::assertSame(['value' => 0], $first->capture());
            self::assertSame(['value' => 0], $second->capture());
        }
        self::assertFalse($transaction->active());
        $transaction->run($first->increment(...));
        self::assertSame(['value' => 1], $first->capture());
    }

    public function testAnotherCoroutineCannotJoinAnUnfinishedTransaction(): void
    {
        $transaction = new MemoryTransaction();
        $counter = new MemoryCounter();
        $transaction->enlist($counter);
        $fiber = new Fiber(static fn (): mixed => $transaction->run(static function () use ($counter): void {
            $counter->increment();
            Fiber::suspend();
        }));
        $fiber->start();
        try {
            $transaction->run($counter->increment(...));
            self::fail('Another request joined the open transaction.');
        } catch (DomainException) {
            self::assertTrue($transaction->active());
        }
        $fiber->resume();
        self::assertFalse($transaction->active());
        self::assertSame(['value' => 1], $counter->capture());
    }
}
