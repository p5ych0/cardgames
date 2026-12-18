<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Runtime;

final readonly class GameServices
{
    public function __construct(public RandomStream $random, public Clock $clock)
    {
    }

    public function copy(): self
    {
        return new self(RandomStream::restore($this->random->snapshot()), $this->clock);
    }
}
