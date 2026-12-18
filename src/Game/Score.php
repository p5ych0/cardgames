<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Game;

use InvalidArgumentException;
use P5ych0\CardGames\Support\Validate;

final readonly class Score
{
    /** @param array<string, ScoreValue> $components */
    public function __construct(public string $subject, public string $label, public string $scope, public array $components)
    {
        Validate::id($subject);
        Validate::text($label);
        Validate::id($scope);
        foreach ($components as $name => $value) {
            if (!is_string($name) || !$value instanceof ScoreValue) {
                throw new InvalidArgumentException('Score components must have names and exact values.');
            }
            Validate::text($name);
        }
    }
}
