<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Support;

use P5ych0\CardGames\Game\GameCommand;
use P5ych0\CardGames\Game\Session;
use P5ych0\CardGames\Game\Viewer;

final class DealScenario
{
    public static function finish(Session $game): Session
    {
        while (in_array($game->snapshot()['state']['state']['phase'], ['shuffle', 'cut', 'deal'], true)) {
            $actor = $game->snapshot()['state']['state']['actor'];
            $actions = $game->view(new Viewer($actor))->actions;
            $action = match (true) {
                isset($actions['keep-shuffle']) => 'keep-shuffle',
                isset($actions['shuffle']) => 'shuffle',
                isset($actions['cut']) => 'cut',
                default => 'deal',
            };
            $arguments = match ($action) {
                'shuffle' => ['type' => 'uniform'],
                'cut' => ['count' => $actions['cut']->input->fields['count']->minimum],
                default => [],
            };
            $game->act(new GameCommand($actor, $action, $game->revision(), $arguments));
        }

        return $game;
    }
}
