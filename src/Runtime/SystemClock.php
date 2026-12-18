<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Runtime;

final class SystemClock implements Clock
{
    public function now(): int
    {
        return time();
    }
}
