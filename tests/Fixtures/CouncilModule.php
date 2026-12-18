<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Fixtures;

use InvalidArgumentException;
use P5ych0\CardGames\Game\Game;
use P5ych0\CardGames\Game\GameDefinition;
use P5ych0\CardGames\Game\GameModule;
use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Game\ModelIdentity;
use P5ych0\CardGames\Game\Player;
use P5ych0\CardGames\Game\PlayerLimits;
use P5ych0\CardGames\Runtime\GameServices;

/** Conformance fixture: asymmetric teams, an interrupt window and a model-owned deadline. */
final class CouncilModule implements GameModule
{
    public function definition(): GameDefinition
    {
        return new GameDefinition(
            new ModelIdentity('council', 'team-challenge', '1', 1, 'no-cards'),
            'Council',
            new PlayerLimits(4, 4, 4),
            rules: ['Teams' => 'Alternating sun and moon seats; first seats are captains.',
                'Flow' => 'Sun bids, Moon may interrupt within 30 seconds, then Sun can claim a timeout.'],
            requiredCapabilities: ['actor-selection']
        );
    }

    public function validateSetup(GameSetup $setup): void
    {
        if (array_map(static fn (Player $player): ?string => $player->team, $setup->players) !== ['sun', 'moon', 'sun', 'moon']) {
            throw new InvalidArgumentException('Council requires two alternating pairs of teammates.');
        }
    }

    public function start(GameSetup $setup, GameServices $services): Game
    {
        return new CouncilGame($setup, $services);
    }

    public function restore(GameSetup $setup, array $state, GameServices $services): Game
    {
        return CouncilGame::restore($setup, $state, $services);
    }
}
