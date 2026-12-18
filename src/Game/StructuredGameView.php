<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Game;

interface StructuredGameView
{
    /** Only public data and this viewer's authorized private data. */
    public function toArray(): array;
}
