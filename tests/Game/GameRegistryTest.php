<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Game;

use InvalidArgumentException;
use P5ych0\CardGames\Examples\Trainer\TrainerModule;
use P5ych0\CardGames\Game\GameCommand;
use P5ych0\CardGames\Game\GameRegistry;
use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Game\Viewer;
use P5ych0\CardGames\Runtime\RandomStream;
use P5ych0\CardGames\Tests\Support\CounterModule;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class GameRegistryTest extends TestCase
{
    public function testInitialCheckpointAndTrainerIdentityStartAtOne(): void
    {
        $registry = new GameRegistry([new TrainerModule()]);
        $session = $registry->start('trainer');
        self::assertSame(1, $session->snapshot()['version']);
        self::assertSame('1', $session->snapshot()['model']['rules_version']);
        self::assertSame(1, $session->snapshot()['model']['state_version']);
        $session->act(new GameCommand('p1', 'deal', 0));
        self::assertSame(1, $session->revision());
        self::assertSame(1, $session->snapshot()['version']);
        self::assertSame($session->snapshot(), $registry->restore($session->snapshot())->snapshot());
    }

    public function testModulesHaveIndependentStateAndCanResume(): void
    {
        $registry = new GameRegistry([new TrainerModule(), new CounterModule()]);
        self::assertSame(['trainer', 'counter'], array_keys($registry->available()));
        $first = $registry->start('counter', GameSetup::numbered(1, ['initial' => 7]));
        $second = $registry->start('counter');
        $first->act(new GameCommand('p1', 'add', 0, ['amount' => 3]));
        self::assertSame(['Value: 0'], $second->view(new Viewer())->lines);
        $restored = $registry->restore($first->snapshot());
        self::assertSame('counter', $restored->gameId);
        self::assertSame($first->snapshot(), $restored->snapshot());
        $restored->act(new GameCommand('p1', 'add', 1));
        self::assertSame(['Value: 10'], $first->view(new Viewer())->lines);
        self::assertSame(['Value: 11'], $restored->view(new Viewer())->lines);
        self::assertSame(2, $restored->revision());
    }

    public function testDuplicateIdsAreRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new GameRegistry([new CounterModule(), new CounterModule()]);
    }

    public function testOnlyModuleObjectsCanBeRegistered(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new GameRegistry(['counter']);
    }

    #[DataProvider('invalidIds')]
    public function testInvalidIdsAreRejected(string $id): void
    {
        $this->expectException(InvalidArgumentException::class);
        new GameRegistry([new CounterModule(name: $id)]);
    }

    public static function invalidIds(): array
    {
        return [[''], ['../trainer'], ['Trainer'], [str_repeat('a', 33)], ['9game']];
    }

    public function testUnknownGameCannotStart(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new GameRegistry([]))->start('missing');
    }

    public function testSoleModelSelectionDoesNotAssumeTheTrainer(): void
    {
        self::assertSame('counter', (new GameRegistry([new CounterModule()]))->singleId());
    }

    public function testAnEmptyRegistryHasNoImplicitGame(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new GameRegistry([]))->singleId();
    }

    public function testSeveralModelsRequireAnExplicitChoice(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new GameRegistry([new TrainerModule(), new CounterModule()]))->singleId();
    }

    #[DataProvider('invalidSetups')]
    public function testSetupIsRejectedBeforeCreatingRandomness(GameSetup $setup): void
    {
        $calls = 0;
        $registry = new GameRegistry([new TrainerModule()], randomFactory: static function () use (&$calls): RandomStream {
            ++$calls;

            return RandomStream::seeded('unused');
        });
        try {
            $registry->start('trainer', $setup);
            self::fail('Invalid setup accepted.');
        } catch (InvalidArgumentException) {
            self::assertSame(0, $calls);
        }
    }

    public static function invalidSetups(): array
    {
        return [[GameSetup::numbered(2)], [GameSetup::numbered(4)], [GameSetup::numbered(3, ['hands' => 0])],
            [GameSetup::numbered(3, ['hands' => '2'])], [GameSetup::numbered(3, ['seed' => 4])]];
    }

    #[DataProvider('invalidSnapshots')]
    public function testInvalidSnapshotsAreRejected(array $snapshot): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new GameRegistry([new CounterModule()]))->restore($snapshot);
    }

    public static function invalidSnapshots(): array
    {
        $valid = (new GameRegistry([new CounterModule()]))->start('counter')->snapshot();
        $cases = [[[]], [array_replace($valid, ['version' => 999])], [$valid + ['class' => 'ArbitraryClass']],
            [array_replace($valid, ['state' => []])], [array_replace($valid, ['state' => 'bad'])],
            [array_replace($valid, ['model' => null])], [array_replace($valid, ['revision' => -1])],
            [array_replace($valid, ['revision' => '0'])], [array_replace($valid, ['setup' => 'bad'])],
            [array_replace($valid, ['random' => 'bad'])], [array_replace($valid, ['random' => []])]];
        foreach (['id' => 'missing', 'ruleset' => 'other', 'rules_version' => '99', 'state_version' => 99,
            'catalog_version' => 'other', 'extra' => true] as $key => $value) {
            $bad = $valid;
            $bad['model'][$key] = $value;
            $cases[] = [$bad];
        }
        $bad = $valid;
        $bad['setup']['options'] = [];
        $cases[] = [$bad];
        $bad = $valid;
        $bad['setup']['players'][] = $bad['setup']['players'][0];
        $cases[] = [$bad];

        return $cases;
    }
}
