<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Runtime;

interface Clock
{
    /** UTC Unix seconds, suitable for persisted deadlines. */
    public function now(): int;
}
