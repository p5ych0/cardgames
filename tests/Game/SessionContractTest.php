<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Game;

use DomainException;
use InvalidArgumentException;
use LogicException;
use P5ych0\CardGames\Game\GameCommand;
use P5ych0\CardGames\Game\GameRegistry;
use P5ych0\CardGames\Game\Viewer;
use P5ych0\CardGames\Tests\Fixtures\ProbeModule;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class SessionContractTest extends TestCase
{
    public function testProjectionsCannotAdvanceCommittedStateOrRandomness(): void
    {
        $module = new ProbeModule();
        $module->mutatingView = true;
        $session = (new GameRegistry([$module]))->start('probe');
        $before = $session->snapshot();
        self::assertSame(['Value: 1'], $session->view(new Viewer('p1'))->lines);
        self::assertSame(['Value: 1'], $session->view(new Viewer())->lines);
        self::assertSame($before, $session->snapshot());
        $session->act(new GameCommand('p1', 'advance', 0));
        self::assertSame(['value' => 1], $session->snapshot()['state']);
        self::assertSame(1, $session->snapshot()['random']['counter']);
    }

    #[DataProvider('rejectedActions')]
    public function testFailedActionsRollBackStateRandomnessAndRevision(string $action): void
    {
        $session = (new GameRegistry([new ProbeModule()]))->start('probe');
        $before = $session->snapshot();
        try {
            $session->act(new GameCommand('p1', $action, 0));
            self::fail('Failed mutation committed.');
        } catch (InvalidArgumentException | DomainException) {
            self::assertSame($before, $session->snapshot());
        }
        $session->act(new GameCommand('p1', 'advance', 0));
        self::assertSame(1, $session->revision());
        self::assertSame(1, $session->snapshot()['random']['counter']);
    }

    public static function rejectedActions(): array
    {
        return [['fail'], ['corrupt'], ['unknown']];
    }

    public function testOriginalCommandCannotBeAppliedTwice(): void
    {
        $session = (new GameRegistry([new ProbeModule()]))->start('probe');
        $command = new GameCommand('p1', 'advance', 0);
        $session->act($command);
        $before = $session->snapshot();
        try {
            $session->act($command);
            self::fail('Repeated revision applied.');
        } catch (DomainException) {
            self::assertSame($before, $session->snapshot());
        }
        $session->act(new GameCommand('p1', 'advance', 1));
        self::assertSame(['value' => 2], $session->snapshot()['state']);
    }

    public function testUnregisteredActorsAndViewersAreRejected(): void
    {
        $session = (new GameRegistry([new ProbeModule()]))->start('probe');
        foreach (['view', 'act'] as $operation) {
            try {
                if ($operation === 'view') {
                    $session->view(new Viewer('outsider'));
                } else {
                    $session->act(new GameCommand('outsider', 'advance', 0));
                }
                self::fail('Unregistered participant accepted.');
            } catch (InvalidArgumentException) {
                self::assertSame(0, $session->revision());
            }
        }
    }

    public function testSpectatorsCannotBeOfferedPlayerActions(): void
    {
        $module = new ProbeModule();
        $module->spectatorActions = true;
        $session = (new GameRegistry([$module]))->start('probe');
        $this->expectException(DomainException::class);
        $session->view(new Viewer());
    }

    public function testRestorationThatConsumesRandomnessIsRejected(): void
    {
        $module = new ProbeModule();
        $registry = new GameRegistry([$module]);
        $session = $registry->start('probe');
        $module->consumeOnRestore = true;
        $this->expectException(LogicException::class);
        $registry->restore($session->snapshot());
    }

    public function testRevisionCannotOverflow(): void
    {
        $registry = new GameRegistry([new ProbeModule()]);
        $snapshot = $registry->start('probe')->snapshot();
        $snapshot['revision'] = PHP_INT_MAX;
        $session = $registry->restore($snapshot);
        $this->expectException(RuntimeException::class);
        $session->act(new GameCommand('p1', 'advance', PHP_INT_MAX));
    }

    public function testInitialStateMustPassTheSameModelValidationAsRestoredState(): void
    {
        $module = new ProbeModule();
        $module->invalidStart = true;
        $this->expectException(InvalidArgumentException::class);
        (new GameRegistry([$module]))->start('probe');
    }
}
