<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Components;

use P5ych0\CardDeck\Shufflers\ShuffleStrategy;

/** The dealer can prepare a pack without receiving access to its mutable piles. */
interface DealingPack
{
    public function shuffle(ShuffleStrategy $strategy): void;

    public function cutAt(int $count): void;
}
