<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Runtime;

use InvalidArgumentException;
use P5ych0\CardDeck\Deck;
use P5ych0\CardGames\Games\Common\Cards;
use P5ych0\CardGames\Runtime\OrderedShuffle;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class OrderedShuffleTest extends TestCase
{
    public function testDrawOrderUsesPhysicalIdsEvenForIdenticalCardsAndCutRotatesTopPacket(): void
    {
        $deck = Deck::from([Cards::pack(32)[0], Cards::pack(32)[0], Cards::pack(32)[0]]);
        $deck->shuffle(new OrderedShuffle([2, 0, 1]));
        $deck->cutAt(1);
        self::assertSame([0, 1, 2], array_column($deck->drawMany(3), 'id'));
        self::assertSame([], (new OrderedShuffle([]))->shuffle([]));
    }

    public static function invalidOrders(): array
    {
        return [[[0, 0]], [['0', 1]], [[1 => 0]], [[true]]];
    }

    #[DataProvider('invalidOrders')]
    public function testRejectsAmbiguousOrNonIntegerOrders(array $order): void
    {
        $this->expectException(InvalidArgumentException::class);
        new OrderedShuffle($order);
    }

    public static function incompleteOrders(): array
    {
        return [[[0]], [[0, 1, 2]], [[0, 3]]];
    }

    #[DataProvider('incompleteOrders')]
    public function testRejectsMissingExtraAndUnknownCards(array $order): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new OrderedShuffle($order))->shuffle([0, 1]);
    }
}
