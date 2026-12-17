<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Game;

interface GameModule
{
    public function id(): string;

    public function title(): string;

    /** @param array<string, string> $options */
    public function start(array $options = []): Game;

    public function restore(array $state): Game;
}
