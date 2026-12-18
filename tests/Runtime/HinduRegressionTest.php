<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Runtime;

use P5ych0\CardDeck\Deck;
use P5ych0\CardDeck\Shufflers\Hindu;
use P5ych0\CardDeck\Shufflers\ShuffleStrategy;
use P5ych0\CardGames\Game\GameCommand;
use P5ych0\CardGames\Game\GameRegistry;
use P5ych0\CardGames\Games\Common\Cards;
use P5ych0\CardGames\Games\Preferans\PreferansModule;
use P5ych0\CardGames\Runtime\RandomStream;
use P5ych0\CardGames\Runtime\ShuffleCatalog;
use P5ych0\CardGames\Runtime\StreamEngine;
use PHPUnit\Framework\TestCase;
use Random\Randomizer;
use RuntimeException;

final class HinduRegressionTest extends TestCase
{
    public function testGoldenOrderCounterAndFollowingShuffleRestoreExactly(): void
    {
        $fixture = json_decode(file_get_contents(dirname(__DIR__) . '/Fixtures/hindu35.json'), true, flags: JSON_THROW_ON_ERROR);
        $catalog = new ShuffleCatalog(allowed: ['hindu']);
        $random = RandomStream::seeded('hindu-35-golden');
        $explicit = RandomStream::restore($random->snapshot());
        $order = $catalog->create('hindu', 1, $random)->shuffle(range(0, 31));
        self::assertSame($fixture['order'], $order);
        self::assertSame($fixture['counter'], $random->snapshot()['counter']);
        self::assertSame($order, (new Hindu(new Randomizer(new StreamEngine($explicit)), 35, 1, 12))->shuffle(range(0, 31)));
        self::assertSame($random->snapshot(), $explicit->snapshot());
        $copy = RandomStream::restore($random->snapshot());
        self::assertSame($catalog->create('hindu', 2, $random)->shuffle($order), $catalog->create('hindu', 2, $copy)->shuffle($order));
        self::assertSame($random->snapshot(), $copy->snapshot());
    }

    public function testSmallPacksSparseIdsAndRepeatedPhysicalPacksArePreserved(): void
    {
        $random = RandomStream::seeded('small-packs');
        $strategy = (new ShuffleCatalog(allowed: ['hindu']))->create('hindu', 1, $random);
        foreach ([[], [9]] as $cards) {
            self::assertSame($cards, $strategy->shuffle($cards));
        }
        self::assertSame(0, $random->snapshot()['counter']);
        self::assertEqualsCanonicalizing([3, 9, 21, 45], $strategy->shuffle([3, 9, 21, 45]));
        $deck = Deck::from([...Cards::pack(32), ...Cards::pack(32)]);
        $physical = $deck->snapshot()['physical_ids'];
        $deck->shuffle($strategy);
        self::assertSame($physical, $deck->snapshot()['physical_ids']);
        self::assertCount(64, array_unique($physical));
        self::assertCount(32, array_unique(array_column($deck->snapshot()['cards'], 'code')));
    }

    public function testSinglePassPreservesOrderInsideEachFixedPacket(): void
    {
        $strategy = new Hindu(new Randomizer(new StreamEngine(RandomStream::seeded('fixed-packets'))), 1, 2, 2);
        self::assertSame([6, 7, 4, 5, 2, 3, 1], $strategy->shuffle([1, 2, 3, 4, 5, 6, 7]));
    }

    public function testExceptionAfterHinduConsumptionRollsBackSessionAndRandomStream(): void
    {
        $factory = static function (int $hand, RandomStream $random): ShuffleStrategy {
            (new Hindu(new Randomizer(new StreamEngine($random)), 35, 1, 12))->shuffle(range(0, 31));
            throw new RuntimeException('Failure after shuffling.');
        };
        $registry = new GameRegistry([new PreferansModule(shuffleFactory: $factory)]);
        $game = $registry->start('preferans-sochi');
        $before = $game->snapshot();
        try {
            $game->act(new GameCommand('p3', 'shuffle', 0, ['type' => 'custom']));
            self::fail('Failed shuffle committed.');
        } catch (RuntimeException) {
            self::assertSame($before, $game->snapshot());
            self::assertSame($before, $registry->restore($before)->snapshot());
        }
    }
}
