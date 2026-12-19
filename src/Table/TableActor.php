<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Table;

use P5ych0\CardGames\Support\Validate;

/** Construct from verified host authentication, never directly from command JSON. */
final readonly class TableActor
{
    private function __construct(public ?string $playerId, public ?string $controllerId, public string $displayName)
    {
    }

    public static function authenticated(string $playerId, string $controllerId, string $displayName): self
    {
        HouseAccount::requirePersonal($playerId);
        Identifiers::require($controllerId);
        Validate::text($displayName);

        return new self($playerId, $controllerId, $displayName);
    }

    public static function system(): self
    {
        return new self(null, null, 'System');
    }

    public function isSystem(): bool
    {
        return $this->playerId === null;
    }
}
