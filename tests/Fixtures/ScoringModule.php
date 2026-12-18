<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Fixtures;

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

/** A focused conformance model: custom timing and arithmetic, not a published card game. */
final class ScoringModule implements GameModule
{
    public function definition(): GameDefinition
    {
        return new GameDefinition(
            new ModelIdentity('scoring', 'lowest-total', '1', 1, 'none'),
            'Custom scoring',
            new PlayerLimits(2, 2, 2),
            new InputSchema(
                new Field('rounds', 'Rounds per match', InputType::Integer, default: 2, minimum: 1, maximum: 3),
                new Field('factor', 'Gain multiplier', InputType::Integer, default: 3, minimum: 1, maximum: 4),
            ),
            [
                'Order' => 'Reverse roster order in odd rounds; roster order in even rounds. First seat settles each round.',
                'Turn score' => 'Provisional points are (gain times factor minus twice the penalty) divided by two.',
                'Round score' => 'Gain of at least four earns another three half-points only when the round is settled.',
                'Final score' => 'At match end only, add five half-points for never taking a penalty.',
                'Victory' => 'The lowest total wins; ties use the lowest last-round total, then a shared result.',
            ]
        );
    }

    public function validateSetup(GameSetup $setup): void
    {
    }

    public function start(GameSetup $setup, GameServices $services): Game
    {
        return new ScoringGame($setup);
    }

    public function restore(GameSetup $setup, array $state, GameServices $services): Game
    {
        return ScoringGame::restore($setup, $state);
    }
}
