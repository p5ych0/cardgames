<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Game;

use DomainException;
use Fiber;
use InvalidArgumentException;
use LogicException;
use P5ych0\CardGames\Game\GameCommand;
use P5ych0\CardGames\Game\GameRegistry;
use P5ych0\CardGames\Runtime\RandomStream;
use P5ych0\CardGames\Tests\Fixtures\ProbeModule;
use P5ych0\CardGames\Tests\Support\CounterModule;
use PHPUnit\Framework\TestCase;

final class WorkerIsolationTest extends TestCase
{
    public function testFactoryRandomnessIsDetachedFromEverySession(): void
    {
        $random = RandomStream::seeded('shared-provider');
        $registry = new GameRegistry([new ProbeModule()], randomFactory: static fn (): RandomStream => $random);
        $first = $registry->start('probe');
        $second = $registry->start('probe');
        $before = $first->snapshot();
        $random->integer(0, 100);
        self::assertSame($before, $first->snapshot());
        self::assertSame($before, $second->snapshot());
        $first->act(new GameCommand('p1', 'advance', 0));
        self::assertSame($before, $second->snapshot());
    }

    public function testFreshModulesCanSuspendIndependentSessionsWithoutCrossTalk(): void
    {
        $modules = [];
        $registry = new GameRegistry([static function () use (&$modules): ProbeModule {
            $module = new ProbeModule();
            $module->onAct = static function (): void {
                Fiber::suspend();
            };
            $modules[] = $module;

            return $module;
        }]);
        $first = $registry->start('probe');
        $second = $registry->start('probe');
        self::assertNotSame($modules[1], $modules[2]);
        $left = new Fiber(static fn (): mixed => $first->act(new GameCommand('p1', 'advance', 0)));
        $right = new Fiber(static fn (): mixed => $second->act(new GameCommand('p1', 'advance', 0)));
        $left->start();
        $right->start();
        self::assertSame(0, $first->revision());
        self::assertSame(0, $second->revision());
        $right->resume();
        self::assertSame(0, $first->revision());
        $left->resume();
        self::assertSame(1, $first->revision());
        self::assertSame(1, $second->revision());
        $registry->restore($first->snapshot());
        self::assertNotSame($modules[1], $modules[3]);
    }

    public function testReentrantCommandIsRejectedAndLockReleasedAfterFailure(): void
    {
        $module = new ProbeModule();
        $module->onAct = static function (): void {
            Fiber::suspend();
        };
        $session = (new GameRegistry([$module]))->start('probe');
        $before = $session->snapshot();
        $fiber = new Fiber(static fn (): mixed => $session->act(new GameCommand('p1', 'fail', 0)));
        $fiber->start();
        try {
            $session->act(new GameCommand('p1', 'advance', 0));
            self::fail('An overlapping command was accepted.');
        } catch (DomainException) {
            self::assertSame($before, $session->snapshot());
        }
        try {
            $fiber->resume();
            self::fail('The probe did not fail.');
        } catch (DomainException) {
            self::assertSame($before, $session->snapshot());
        }
        $module->onAct = null;
        $session->act(new GameCommand('p1', 'advance', 0));
        self::assertSame(1, $session->revision());
    }

    public function testInvalidFactoryResultIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new GameRegistry([static fn (): string => 'not a module']);
    }

    public function testFactoryCannotChangeItsRegisteredDefinition(): void
    {
        $name = 'counter';
        $registry = new GameRegistry([static function () use (&$name): CounterModule {
            return new CounterModule(name: $name);
        }]);
        $name = 'changed';
        $this->expectException(LogicException::class);
        $registry->start('counter');
    }
}
