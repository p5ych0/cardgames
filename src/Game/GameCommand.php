<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Game;

use InvalidArgumentException;
use P5ych0\CardGames\Support\Validate;

final readonly class GameCommand
{
    public function __construct(
        public string $actor,
        public string $action,
        public int $expectedRevision,
        public array $arguments = [],
    ) {
        Validate::id($actor);
        Validate::id($action);
        if ($expectedRevision < 0) {
            throw new InvalidArgumentException('The expected revision cannot be negative.');
        }
    }
}
