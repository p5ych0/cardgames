<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Game;

use P5ych0\CardGames\Runtime\GameServices;

interface GameModule
{
    public function definition(): GameDefinition;

    /** Reject invalid configuration before consuming randomness or creating state. */
    public function validateSetup(GameSetup $setup): void;

    public function start(GameSetup $setup, GameServices $services): Game;

    /** Reconstruction must not consume randomness or advance time-dependent state. */
    public function restore(GameSetup $setup, array $state, GameServices $services): Game;
}
