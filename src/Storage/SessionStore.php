<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Storage;

use P5ych0\CardGames\Game\Session;

interface SessionStore
{
    public function create(string $name, Session $session): void;

    public function load(string $name): Session;

    /** @param callable(Session): void $operation */
    public function update(string $name, callable $operation): Session;
}
