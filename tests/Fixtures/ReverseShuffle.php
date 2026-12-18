<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Fixtures;

use P5ych0\CardDeck\Shufflers\ShuffleStrategy;

final class ReverseShuffle implements ShuffleStrategy
{
    public function shuffle(array $cards): array
    {
        return array_reverse($cards);
    }
}
