<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Fixtures;

use InvalidArgumentException;
use P5ych0\CardGames\Game\Game;
use P5ych0\CardGames\Game\GameDefinition;
use P5ych0\CardGames\Game\GameModule;
use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Game\ModelIdentity;
use P5ych0\CardGames\Game\PlayerLimits;
use P5ych0\CardGames\Input\Field;
use P5ych0\CardGames\Input\InputSchema;
use P5ych0\CardGames\Input\InputType;
use P5ych0\CardGames\Runtime\GameServices;

/** Conformance fixture, not an implementation of a published commercial game. */
final class DraftModule implements GameModule
{
    public function definition(): GameDefinition
    {
        return new GameDefinition(
            new ModelIdentity('draft', 'cooperative-hidden-selection', '1', 1, 'garden-v1'),
            'Garden draft',
            new PlayerLimits(2, 4, 2, [2, 4]),
            new InputSchema(new Field('packs', 'Combined three-card packs', InputType::Integer, default: 2, minimum: 1, maximum: 4)),
            ['Deal' => 'First seat receives two cards, others one. Own faces are hidden, other hands are visible.',
                'Flow' => 'Commit independently, reveal together, then choose a new shuffle strategy for round two.',
                'Supply' => 'First seat can transfer a wild card from the reserve and add an event during play.'],
            ['actor-selection', 'interactive-input']
        );
    }

    public function validateSetup(GameSetup $setup): void
    {
        if ($setup->options['packs'] * 3 < count($setup->players) + 1) {
            throw new InvalidArgumentException('This roster needs more cards than the configured packs contain.');
        }
    }

    public function start(GameSetup $setup, GameServices $services): Game
    {
        return new DraftGame($setup, $services, DraftTable::start($setup, $services));
    }

    public function restore(GameSetup $setup, array $state, GameServices $services): Game
    {
        return DraftGame::restore($setup, $state, $services);
    }
}
