<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Game;

use LogicException;
use P5ych0\CardGames\Runtime\GameServices;

final class GameRestorer
{
    public static function restore(GameModule $module, GameSetup $setup, array $state, GameServices $services): Game
    {
        $before = $services->random->snapshot();
        $game = $module->restore($setup, $state, $services);
        if ($services->random->snapshot() !== $before) {
            throw new LogicException('Model restoration must not consume randomness.');
        }

        return $game;
    }
}
