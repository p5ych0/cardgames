<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Runtime;

final readonly class GameServices
{
    public ValidationCache $validation;

    public function __construct(public RandomStream $random, public Clock $clock, ?ValidationCache $validation = null)
    {
        $this->validation = $validation?->copy() ?? new ValidationCache();
    }

    public function copy(): self
    {
        return new self(RandomStream::restore($this->random->snapshot()), $this->clock, $this->validation);
    }
}
