<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Runtime;

use InvalidArgumentException;
use P5ych0\CardDeck\Deck;
use P5ych0\CardDeck\Shufflers\ShuffleStrategy;
use P5ych0\CardGames\Games\Common\Cards;
use P5ych0\CardGames\Runtime\OrderedShuffle;
use P5ych0\CardGames\Runtime\RandomStream;
use P5ych0\CardGames\Runtime\ShuffleCatalog;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ShuffleCatalogTest extends TestCase
{
    public static function standardTypes(): array
    {
        return [['uniform'], ['riffle'], ['overhand'], ['hindu']];
    }

    #[DataProvider('standardTypes')]
    public function testEveryBuiltInPreservesCardsAndReplaysFromTheSavedStream(string $type): void
    {
        $catalog = new ShuffleCatalog();
        $random = RandomStream::seeded('catalog');
        $copy = RandomStream::restore($random->snapshot());
        $first = $catalog->create($type, 1, $random)->shuffle(range(0, 31));
        $replayed = $catalog->create($type, 1, $copy)->shuffle(range(0, 31));
        self::assertSame($first, $replayed);
        self::assertEqualsCanonicalizing(range(0, 31), $first);
        self::assertNotSame(range(0, 31), $first);
        self::assertGreaterThan(0, $random->snapshot()['counter']);
        self::assertSame($random->snapshot(), $copy->snapshot());
    }

    public function testCustomFactoryReceivesHandAndTransactionalStream(): void
    {
        $random = RandomStream::seeded('custom');
        $factory = static function (int $hand, RandomStream $received) use ($random): ShuffleStrategy {
            self::assertSame(7, $hand);
            self::assertSame($random, $received);

            return new OrderedShuffle(range(0, 31));
        };
        $catalog = new ShuffleCatalog(['scripted' => ['label' => 'Scripted deal', 'factory' => $factory]]);
        self::assertSame('Scripted deal', $catalog->choices()['scripted']);
        $deck = Deck::from(Cards::pack(32));
        $deck->shuffle($catalog->create('scripted', 7, $random));
        self::assertSame(range(0, 31), array_column($deck->drawMany(32), 'id'));
        self::assertSame(0, $random->snapshot()['counter']);
    }

    public static function invalidDefinitions(): array
    {
        $factory = static fn (int $hand, RandomStream $random): ShuffleStrategy => new OrderedShuffle([]);

        return [
            [[0 => ['label' => 'Numeric', 'factory' => $factory]]],
            [['uniform' => ['label' => 'Reserved', 'factory' => $factory]]],
            [['bad id' => ['label' => 'Invalid ID', 'factory' => $factory]]],
            [['custom' => 'not a definition']],
            [['custom' => ['factory' => $factory]]],
            [['custom' => ['label' => 'Extra', 'factory' => $factory, 'extra' => 1]]],
            [['custom' => ['label' => 1, 'factory' => $factory]]],
            [['custom' => ['label' => '', 'factory' => $factory]]],
            [['custom' => ['label' => "line\nbreak", 'factory' => $factory]]],
            [['custom' => ['label' => 'Untrusted', 'factory' => 'shuffle']]],
        ];
    }

    #[DataProvider('invalidDefinitions')]
    public function testRejectsMalformedOrConflictingDefinitions(array $definitions): void
    {
        $this->expectException(InvalidArgumentException::class);
        new ShuffleCatalog($definitions);
    }

    public static function invalidSelections(): array
    {
        return [['unknown', 1], ['uniform', 0], ['riffle', -1]];
    }

    #[DataProvider('invalidSelections')]
    public function testInvalidSelectionDoesNotConsumeTheStream(string $type, int $hand): void
    {
        $random = RandomStream::seeded('invalid');
        try {
            (new ShuffleCatalog())->create($type, $hand, $random);
            self::fail('Invalid selection accepted.');
        } catch (InvalidArgumentException) {
            self::assertSame(0, $random->snapshot()['counter']);
        }
    }
}
