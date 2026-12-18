<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Games\Common;

use DomainException;
use P5ych0\CardDeck\Deck;
use P5ych0\CardDeck\Shufflers\ShuffleStrategy;
use P5ych0\CardGames\Games\Common\Cards;
use P5ych0\CardGames\Games\Common\CardTable;
use P5ych0\CardGames\Runtime\OrderedShuffle;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class CardTableAtomicTest extends TestCase
{
    public function testShuffleCannotReenterAndChangeTheLiveTable(): void
    {
        $table = CardTable::unshuffled(Cards::pack(32), ['hand']);
        $before = $table->snapshot();
        $strategy = new class ($table) implements ShuffleStrategy {
            public function __construct(private readonly CardTable $table)
            {
            }

            public function shuffle(array $cards): array
            {
                $this->table->draw('hand');

                return $cards;
            }
        };
        try {
            $table->reset($strategy);
            self::fail('Reentrant mutation accepted.');
        } catch (DomainException) {
            self::assertSame($before, $table->snapshot());
        }
        $table->draw('hand');
        self::assertCount(1, $table->ids('hand'));
    }

    public function testFailedResetKeepsStockZonesDiscardAndCatalog(): void
    {
        $table = CardTable::unshuffled(Cards::pack(32), ['hand', 'pile']);
        $table->draw('hand', 3);
        $table->move($table->ids('hand')[0], 'hand', 'pile');
        $table->discard('pile');
        $before = $table->snapshot();
        $strategy = new class implements ShuffleStrategy {
            public function shuffle(array $cards): array
            {
                throw new RuntimeException('Shuffle failed after collection.');
            }
        };
        foreach (['reset', 'shuffle'] as $method) {
            try {
                $table->$method($strategy);
                self::fail('Failed shuffle committed.');
            } catch (RuntimeException) {
                self::assertSame($before, $table->snapshot());
                self::assertCount(2, $table->codes('hand'));
            }
        }
    }

    public function testSparseIdsAndRepeatedCardsSurviveResetExchangeAndRestore(): void
    {
        $card = Cards::pack(32)[0];
        $deck = Deck::from([$card, $card, $card, $card]);
        $deck->transferTo(Deck::from([]), $deck->draw());
        $state = ['deck' => $deck->snapshot(), 'zones' => ['a' => [], 'b' => []]];
        $cards = [$card, $card, $card];
        $table = CardTable::restore($state, $cards, ['a', 'b']);
        $ids = array_keys($state['deck']['cards']);
        $table->reset(new OrderedShuffle($ids));
        $table->draw('a', 3);
        self::assertSame($ids, $table->ids('a'));
        self::assertSame(array_fill(0, 3, $card->code), $table->codes('a'));
        $table->move($ids[1], 'a', 'b');
        $copy = CardTable::restore($table->snapshot(), $cards, ['a', 'b']);
        self::assertSame($table->snapshot(), $copy->snapshot());
        $copy->collect();
        self::assertSame($state['deck']['physical_ids'], $copy->snapshot()['deck']['physical_ids']);
        self::assertCount(3, array_unique($copy->snapshot()['deck']['physical_ids']));
    }
}
