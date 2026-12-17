<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Examples\Trainer;

use InvalidArgumentException;
use P5ych0\CardGames\Game\Game;
use P5ych0\CardGames\Game\GameModule;

final class TrainerModule implements GameModule
{
    public function id(): string
    {
        return 'trainer';
    }

    public function title(): string
    {
        return 'Deal trainer (3 x 10 + 2)';
    }

    public function start(array $options = []): Game
    {
        $seat = $options['seat'] ?? '1';
        if (array_diff(array_keys($options), ['seat']) !== [] || !in_array($seat, ['1', '2', '3'], true)) {
            throw new InvalidArgumentException('The trainer accepts only --seat=1, --seat=2 or --seat=3.');
        }

        return TrainerGame::start((int) $seat - 1);
    }

    public function restore(array $state): Game
    {
        return TrainerGame::restore($state);
    }
}
