<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Game;

use P5ych0\CardGames\Support\Validate;

/** A perspective supplied by a trusted adapter, not an authentication credential. */
final readonly class Viewer
{
    public function __construct(public ?string $playerId = null)
    {
        if ($playerId !== null) {
            Validate::id($playerId);
        }
    }
}
