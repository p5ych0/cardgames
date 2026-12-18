<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Table;

use P5ych0\CardGames\Runtime\Clock;

final class MutableClock implements Clock
{
    public int $time = 1800000000;

    public function now(): int
    {
        return $this->time;
    }
}
