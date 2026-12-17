<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Game;

final readonly class GameView
{
    /** @param list<string> $lines
     *  @param array<string, string> $actions Action ID => menu label.
     */
    public function __construct(
        public string $title,
        public array $lines,
        public array $actions,
        public bool $complete,
    ) {
    }
}
