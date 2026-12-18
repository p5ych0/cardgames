<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Runtime;

use Random\Engine;
use Random\RandomException;
use RuntimeException;

/** Keeps CardDeck's Randomizer-based strategies inside the session transaction. */
final readonly class StreamEngine implements Engine
{
    public function __construct(private RandomStream $stream)
    {
    }

    public function generate(): string
    {
        try {
            return pack(
                'V2',
                $this->stream->integer(-2147483648, 2147483647),
                $this->stream->integer(-2147483648, 2147483647),
            );
        } catch (RuntimeException $error) {
            throw new RandomException('The session random stream is exhausted.', previous: $error);
        }
    }
}
