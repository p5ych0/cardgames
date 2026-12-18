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

final readonly class LifecycleModule implements GameModule
{
    public function definition(): GameDefinition
    {
        return new GameDefinition(new ModelIdentity('lifecycle', 'policy-fixture', '1', 1, 'no-cards'), 'Lifecycle',
            new PlayerLimits(2, 6, 2), new InputSchema(
                new Field('stack', 'Stack', InputType::Integer, default: 600, minimum: 10, maximum: 1000),
                new Field('policy', 'Policy', InputType::Choice, default: 'finish', choices: [
                    'finish' => 'Finish', 'continue' => 'Continue', 'fail' => 'Throw after mutation', 'corrupt' => 'Invalid checkpoint',
                ])));
    }

    public function validateSetup(GameSetup $setup): void
    {
    }

    public function start(GameSetup $setup, GameServices $services): Game
    {
        return new LifecycleGame($setup, $services);
    }

    public function restore(GameSetup $setup, array $state, GameServices $services): Game
    {
        return LifecycleGame::restore($setup, $services, $state);
    }
}
