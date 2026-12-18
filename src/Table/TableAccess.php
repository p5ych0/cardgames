<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Table;

use DomainException;
use SensitiveParameter;

final readonly class TableAccess
{
    public function visible(Table $table, TableActor $actor, int $now): bool
    {
        if ($table->config()->visibility === TableVisibility::Public || $actor->playerId === $table->ownerId
            || $table->seat($actor->playerId) !== null
        ) {
            return true;
        }
        foreach ($table->invitations() as $invitation) {
            if ($actor->playerId !== null && $invitation->permits($actor->playerId, $now)) {
                return true;
            }
        }

        return false;
    }

    public function requireView(Table $table, TableActor $actor, int $now): void
    {
        if (!$this->visible($table, $actor, $now)) {
            throw new DomainException('The table is not accessible.');
        }
        $seat = $table->seat($actor->playerId);
        if ($seat !== null && $seat->controllerId !== $actor->controllerId) {
            throw new DomainException('This controller has been replaced. Reconnect through verified authentication.');
        }
    }

    public function requireOwner(Table $table, TableActor $actor): void
    {
        if ($actor->playerId !== $table->ownerId) {
            throw new DomainException('Only the table owner can change these terms.');
        }
    }

    public function requireJoin(Table $table, TableActor $actor, int $now, #[SensitiveParameter] ?string $token): void
    {
        if ($actor->isSystem()) {
            throw new DomainException('An authenticated player is required.');
        }
        if ($table->config()->visibility === TableVisibility::Public || $table->ownerId === $actor->playerId) {
            return;
        }
        foreach ($table->invitations() as $invitation) {
            if ($token !== null && $invitation->accepts($actor->playerId, $now, $token)) {
                return;
            }
        }

        throw new DomainException('A current invitation for this player and table is required.');
    }
}
