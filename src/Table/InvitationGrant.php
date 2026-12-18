<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Table;

use SensitiveParameter;

/** A one-time owner response; never include the token in a shared table view. */
final readonly class InvitationGrant
{
    public function __construct(public string $id, #[SensitiveParameter] public string $token,
        public int $expiresAt, public TableView $table)
    {
    }
}
