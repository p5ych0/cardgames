<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Game;

/** Opt-in for models with typed setup inputs beyond scalar CLI options. */
interface SetupNormalizer
{
    public function normalizeSetup(GameSetup $setup, bool $defaults): GameSetup;
}
