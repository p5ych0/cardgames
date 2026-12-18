<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Table;

use DomainException;

final readonly class LocalParticipationPolicy implements ParticipationPolicy
{
    public function require(TableActor $actor, TableConfig $config, string $operation): void
    {
        if ($actor->isSystem() || $config->entryRequirements !== []) {
            throw new DomainException('An authenticated player and a registered adapter for external requirements are necessary.');
        }
    }
}
