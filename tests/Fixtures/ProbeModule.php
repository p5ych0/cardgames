<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Fixtures;

use Closure;
use InvalidArgumentException;
use P5ych0\CardGames\Game\Game;
use P5ych0\CardGames\Game\GameDefinition;
use P5ych0\CardGames\Game\GameModule;
use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Game\ModelIdentity;
use P5ych0\CardGames\Game\PlayerLimits;
use P5ych0\CardGames\Runtime\GameServices;

final class ProbeModule implements GameModule
{
    public ?Closure $onAct = null;
    public bool $consumeOnRestore = false;
    public bool $mutatingView = false;
    public bool $spectatorActions = false;
    public bool $invalidStart = false;

    public function definition(): GameDefinition
    {
        return new GameDefinition(new ModelIdentity('probe', 'atomicity', '1', 1, 'none'), 'Probe', new PlayerLimits(1, 1, 1));
    }

    public function validateSetup(GameSetup $setup): void
    {
    }

    public function start(GameSetup $setup, GameServices $services): Game
    {
        return new ProbeGame($this->invalidStart ? -1 : 0, $services, $this->mutatingView, $this->spectatorActions, $this->onAct);
    }

    public function restore(GameSetup $setup, array $state, GameServices $services): Game
    {
        if (count($state) !== 1 || !is_int($state['value'] ?? null) || $state['value'] < 0) {
            throw new InvalidArgumentException('Invalid probe checkpoint.');
        }
        if ($this->consumeOnRestore) {
            $services->random->integer(0, 10);
        }

        return new ProbeGame($state['value'], $services, $this->mutatingView, $this->spectatorActions, $this->onAct);
    }
}
