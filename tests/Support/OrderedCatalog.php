<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Support;

use P5ych0\CardDeck\Shufflers\ShuffleStrategy;
use P5ych0\CardGames\Runtime\OrderedShuffle;
use P5ych0\CardGames\Runtime\RandomStream;
use P5ych0\CardGames\Runtime\ShuffleCatalog;
use RuntimeException;

final class OrderedCatalog
{
    public static function fromCodes(array $cards, array $draws): ShuffleCatalog
    {
        $ids = [];
        foreach ($draws as $code) {
            $matches = array_diff(array_keys(array_column($cards, 'code'), $code, true), $ids);
            $ids[] = array_values($matches)[0] ?? throw new RuntimeException('The scripted card is absent.');
        }
        $order = [...$ids, ...array_values(array_diff(array_keys($cards), $ids))];

        return new ShuffleCatalog(['ordered' => ['label' => 'Test order',
            'factory' => static fn (int $hand, RandomStream $random): ShuffleStrategy => new OrderedShuffle($order)]], ['ordered']);
    }
}
