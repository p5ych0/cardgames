<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Table;

enum TableStatus: string
{
    case Waiting = 'waiting';
    case Running = 'running';
    case Paused = 'paused';
    case Settling = 'settling';
    case Closed = 'closed';
}
