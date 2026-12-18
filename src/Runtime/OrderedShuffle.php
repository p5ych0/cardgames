<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Runtime;

use InvalidArgumentException;
use P5ych0\CardDeck\Shufflers\ShuffleStrategy;

/** Exact top-first draw order for scenarios; IDs distinguish identical physical cards. */
final readonly class OrderedShuffle implements ShuffleStrategy
{
    public function __construct(private array $drawOrder)
    {
        if (!array_is_list($drawOrder) || count(array_filter($drawOrder, is_int(...))) !== count($drawOrder)
            || count(array_unique($drawOrder, SORT_REGULAR)) !== count($drawOrder)
        ) {
            throw new InvalidArgumentException('Draw order must be a list of distinct integer card IDs.');
        }
    }

    public function shuffle(array $cards): array
    {
        if (count($cards) !== count($this->drawOrder) || array_diff($cards, $this->drawOrder) !== []) {
            throw new InvalidArgumentException('Draw order must contain every stock card exactly once.');
        }

        return array_reverse($this->drawOrder);
    }
}
