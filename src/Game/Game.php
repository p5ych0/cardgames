<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Game;

interface Game
{
    public function view(): GameView;

    /** @param array<string, string> $arguments */
    public function act(string $action, array $arguments = []): void;

    /** Private state, including hidden information. Never render this to a player. */
    public function snapshot(): array;
}
