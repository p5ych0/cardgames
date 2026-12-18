<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Game;

use InvalidArgumentException;

/** Exact presentation of a model-computed quantity; the host does not do scoring arithmetic. */
final readonly class ScoreValue
{
    public function __construct(public int $numerator, public int $denominator = 1)
    {
        if ($denominator < 1) {
            throw new InvalidArgumentException('A score denominator must be positive.');
        }
    }

    public function text(): string
    {
        return $this->denominator === 1 ? (string) $this->numerator : $this->numerator . '/' . $this->denominator;
    }
}
