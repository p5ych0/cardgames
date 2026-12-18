<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Games;

use DomainException;
use InvalidArgumentException;
use P5ych0\CardDeck\Shufflers\ShuffleStrategy;
use P5ych0\CardGames\Game\GameCommand;
use P5ych0\CardGames\Game\GameModule;
use P5ych0\CardGames\Game\GameRegistry;
use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Game\Viewer;
use P5ych0\CardGames\Games\Durak\DurakModule;
use P5ych0\CardGames\Games\Holdem\HoldemModule;
use P5ych0\CardGames\Games\Preferans\PreferansModule;
use P5ych0\CardGames\Games\TwentyOne\TwentyOneModule;
use P5ych0\CardGames\Runtime\OrderedShuffle;
use P5ych0\CardGames\Runtime\RandomStream;
use P5ych0\CardGames\Runtime\ShuffleCatalog;
use P5ych0\CardGames\Tests\Support\DealScenario;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DealingTest extends TestCase
{
    public static function models(): array
    {
        return [['durak', 36], ['durak-transfer', 36], ['holdem', 52], ['preferans-sochi', 32],
            ['preferans-leningrad', 32], ['ochko', 36], ['blackjack', 52]];
    }

    private static function module(string $id, ShuffleCatalog $catalog): GameModule
    {
        return match ($id) {
            'durak', 'durak-transfer' => new DurakModule($id === 'durak-transfer', $catalog),
            'holdem' => new HoldemModule($catalog),
            'preferans-sochi', 'preferans-leningrad' => new PreferansModule($id === 'preferans-leningrad', shufflers: $catalog),
            default => new TwentyOneModule($id === 'blackjack', $catalog),
        };
    }

    #[DataProvider('models')]
    public function testEachProfileUsesCustomDealerStrategyAndNeverShufflesOnRestore(string $id, int $size): void
    {
        $calls = 0;
        $factory = static function (int $hand, RandomStream $random) use (&$calls, $size): ShuffleStrategy {
            ++$calls;
            self::assertSame(1, $hand);

            return new OrderedShuffle(range(0, $size - 1));
        };
        $catalog = new ShuffleCatalog(['scripted' => ['label' => 'Scripted', 'factory' => $factory]]);
        $module = self::module($id, $catalog);
        $registry = new GameRegistry([$module]);
        $options = $id === 'blackjack' ? ['decks' => 1, 'shuffle' => 'scripted'] : [];
        $game = $registry->start($id, GameSetup::numbered($module->definition()->players->default, $options));
        if ($id !== 'blackjack') {
            self::assertSame(0, $calls);
            $actor = $game->snapshot()['state']['state']['actor'];
            $game->act(new GameCommand($actor, 'shuffle', $game->revision(), ['type' => 'scripted']));
        }
        self::assertSame(1, $calls);
        self::assertSame(range($size - 1, 0), $game->snapshot()['state']['table']['deck']['stock']);
        $snapshot = $game->snapshot();
        $game = $registry->restore($snapshot);
        self::assertSame([], $game->view(new Viewer())->actions);
        self::assertSame($snapshot, $game->snapshot());
        DealScenario::finish($game);
        self::assertSame(1, $calls);
        self::assertSame('dealt', $game->snapshot()['state']['dealer']['rounds'][0]['phase']);
        self::assertSame('scripted', $game->snapshot()['state']['dealer']['rounds'][0]['shuffle']);
    }

    #[DataProvider('models')]
    public function testIllegalEarlyDealLeavesTheEntireSessionUnchanged(string $id, int $size): void
    {
        $module = self::module($id, new ShuffleCatalog());
        $registry = new GameRegistry([$module]);
        $game = $registry->start($id);
        $before = $game->snapshot();
        try {
            $game->act(new GameCommand('p1', 'deal', $game->revision()));
            self::fail('A deal was accepted before shuffle/cut.');
        } catch (DomainException) {
            self::assertSame($before, $game->snapshot());
        }
    }

    #[DataProvider('models')]
    public function testCheckpointCannotSubstituteDifferentCutRules(string $id, int $size): void
    {
        $registry = new GameRegistry([self::module($id, new ShuffleCatalog())]);
        $snapshot = $registry->start($id)->snapshot();
        ++$snapshot['state']['dealer']['rounds'][0]['maximum'];
        $this->expectException(InvalidArgumentException::class);
        $registry->restore($snapshot);
    }

    public static function optionalCuts(): array
    {
        return [['durak'], ['durak-transfer'], ['holdem'], ['ochko'], ['blackjack']];
    }

    #[DataProvider('optionalCuts')]
    public function testProfilesWithoutACutSkipOnlyThatStep(string $id): void
    {
        $module = self::module($id, new ShuffleCatalog());
        $registry = new GameRegistry([$module]);
        $game = $registry->start($id, GameSetup::numbered($module->definition()->players->default, ['cut' => false]));
        if ($id !== 'blackjack') {
            $actor = $game->snapshot()['state']['state']['actor'];
            $game->act(new GameCommand($actor, 'shuffle', $game->revision(), ['type' => 'overhand']));
            self::assertSame(['deal'], array_keys($game->view(new Viewer($actor))->actions));
        }
        DealScenario::finish($game);
        $round = $game->snapshot()['state']['dealer']['rounds'][0];
        self::assertNull($round['cutter']);
        self::assertNull($round['cut']);
    }
}
