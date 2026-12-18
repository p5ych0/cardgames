<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Table;

/** The host rechecks external profile and room requirements, without provider I/O. */
interface ParticipationPolicy
{
    public function require(TableActor $actor, TableConfig $config, string $operation): void;
}
