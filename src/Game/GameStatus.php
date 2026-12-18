<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Game;

enum GameStatus: string
{
    case Active = 'active';
    case Waiting = 'waiting';
    case Paused = 'paused';
    case Finished = 'finished';
    case Aborted = 'aborted';

    public function isTerminal(): bool
    {
        return $this === self::Finished || $this === self::Aborted;
    }
}
