<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Game;

use InvalidArgumentException;
use P5ych0\CardGames\Game\GameRegistry;
use P5ych0\CardGames\Examples\Trainer\TrainerModule;
use P5ych0\CardGames\Tests\Support\CounterModule;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class GameRegistryTest extends TestCase
{
    public function testModulesHaveIndependentStateAndCanResume(): void
    {
        $registry = new GameRegistry(new TrainerModule(), new CounterModule());
        self::assertSame(['trainer', 'counter'], array_keys($registry->available()));
        $first = $registry->start('counter', ['initial' => '7']);
        $second = $registry->start('counter');
        $first->act('add', ['amount' => '3']);
        self::assertSame(['Value: 0'], $second->view()->lines);
        $restored = $registry->restore($first->snapshot());
        self::assertSame('counter', $restored->gameId);
        self::assertSame(['Value: 10'], $restored->view()->lines);
        $restored->act('add');
        self::assertSame(['Value: 10'], $first->view()->lines);
        self::assertSame(['Value: 11'], $restored->view()->lines);
    }

    public function testDuplicateIdsAreRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new GameRegistry(new CounterModule(), new CounterModule());
    }

    #[DataProvider('invalidIds')]
    public function testInvalidIdsAreRejected(string $id): void
    {
        $this->expectException(InvalidArgumentException::class);
        new GameRegistry(new CounterModule(name: $id));
    }

    public static function invalidIds(): array
    {
        return [[''], ['../trainer'], ['Trainer'], [str_repeat('a', 33)], ['9game']];
    }

    public function testUnknownGameCannotStart(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new GameRegistry())->start('missing');
    }

    public function testSoleModelSelectionDoesNotAssumeTheTrainer(): void
    {
        self::assertSame('counter', (new GameRegistry(new CounterModule()))->singleId());
    }

    public function testAnEmptyRegistryHasNoImplicitGame(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new GameRegistry())->singleId();
    }

    public function testSeveralModelsRequireAnExplicitChoice(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new GameRegistry(new TrainerModule(), new CounterModule()))->singleId();
    }

    #[DataProvider('invalidSnapshots')]
    public function testInvalidSnapshotsAreRejected(array $snapshot): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new GameRegistry(new TrainerModule(), new CounterModule()))->restore($snapshot);
    }

    public static function invalidSnapshots(): array
    {
        $valid = ['version' => 1, 'game' => 'counter', 'state' => ['value' => 0]];

        return [[[]], [array_replace($valid, ['version' => 2])], [array_replace($valid, ['game' => 'missing'])],
            [array_replace($valid, ['game' => 1])], [array_replace($valid, ['state' => 'bad'])],
            [$valid + ['class' => 'ArbitraryClass']], [array_replace($valid, ['state' => []])]];
    }
}
