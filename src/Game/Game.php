<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Game;

interface Game
{
    public function view(Viewer $viewer): GameView;

    public function act(GameCommand $command): void;

    /** Private state, including hidden information. Never render this to a player. */
    public function snapshot(): array;
}
