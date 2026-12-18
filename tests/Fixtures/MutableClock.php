<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Fixtures;

use P5ych0\CardGames\Runtime\Clock;

final class MutableClock implements Clock
{
    public function __construct(public int $timestamp = 1000)
    {
    }

    public function now(): int
    {
        return $this->timestamp;
    }
}
