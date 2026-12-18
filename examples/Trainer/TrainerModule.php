<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Examples\Trainer;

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

final class TrainerModule implements GameModule
{
    public function definition(): GameDefinition
    {
        return new GameDefinition(
            new ModelIdentity('trainer', 'three-hands-and-talon', '1', 1, 'standard-32-v1'),
            'Deal trainer (3 x 10 + 2)',
            new PlayerLimits(3, 3, 3),
            new InputSchema(new Field('hands', 'Number of practice hands', InputType::Integer, default: 1, minimum: 1, maximum: 20)),
            [
                'Cards' => '32 standard cards; each later hand reuses the same physical pack.',
                'Deal' => 'Reserve two cards first, then deal two per seat in roster order for five rounds.',
                'Actors' => 'Any participant may operate the trainer; a spectator has no actions.',
                'Pause' => 'Any participant may pause or resume; this untimed exercise has no clock penalty.',
                'End' => 'After a hand, continue until the configured number of hands is complete; abort is also available.',
                'Scoring' => 'Progress counts only: cards in each hand and completed practice hands; no competitive winner.',
            ],
        );
    }

    public function validateSetup(GameSetup $setup): void
    {
        $this->definition()->players->requireCount(count($setup->players));
        $this->definition()->options->normalize($setup->options, false);
    }

    public function start(GameSetup $setup, GameServices $services): Game
    {
        $this->validateSetup($setup);

        return TrainerGame::start($setup, $services);
    }

    public function restore(GameSetup $setup, array $state, GameServices $services): Game
    {
        $this->validateSetup($setup);

        return TrainerGame::restore($setup, $state, $services);
    }
}
