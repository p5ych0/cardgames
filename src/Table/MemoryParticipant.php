<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Table;

interface MemoryParticipant
{
    /** Detached scalar-array state only. */
    public function capture(): array;

    public function rollback(array $state): void;
}
