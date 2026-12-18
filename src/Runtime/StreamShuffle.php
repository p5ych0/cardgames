<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Runtime;

use P5ych0\CardDeck\Shufflers\ShuffleStrategy;

final readonly class StreamShuffle implements ShuffleStrategy
{
    public function __construct(private RandomStream $stream)
    {
    }

    public function shuffle(array $cards): array
    {
        return $this->stream->shuffle($cards);
    }
}
