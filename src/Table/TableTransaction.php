<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Table;

use Closure;

/** Every related repository and funding adapter must join this same boundary. */
interface TableTransaction
{
    public function run(Closure $operation): mixed;

    public function active(): bool;
}
