<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Support;

use InvalidArgumentException;
use P5ych0\CardGames\Game\ActionDefinition;
use P5ych0\CardGames\Game\Game;
use P5ych0\CardGames\Game\GameCommand;
use P5ych0\CardGames\Game\GameDefinition;
use P5ych0\CardGames\Game\GameModule;
use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Game\GameStatus;
use P5ych0\CardGames\Game\GameView;
use P5ych0\CardGames\Game\ModelIdentity;
use P5ych0\CardGames\Game\PlayerLimits;
use P5ych0\CardGames\Game\Viewer;
use P5ych0\CardGames\Input\Field;
use P5ych0\CardGames\Input\InputSchema;
use P5ych0\CardGames\Input\InputType;
use P5ych0\CardGames\Runtime\GameServices;

/** An unrelated model proves that routing and persistence contain no trainer rules. */
final class CounterModule implements GameModule, Game
{
    public function __construct(private int $value = 0, private readonly string $name = 'counter', private readonly array $capabilities = [])
    {
    }

    public function definition(): GameDefinition
    {
        return new GameDefinition(
            new ModelIdentity($this->name, 'counting', '1', 1, 'none'),
            'Counter',
            new PlayerLimits(1, 1, 1),
            new InputSchema(new Field('initial', 'Initial value', InputType::Integer, default: 0)),
            requiredCapabilities: $this->capabilities
        );
    }

    public function validateSetup(GameSetup $setup): void
    {
        $this->definition()->players->requireCount(count($setup->players));
        $this->definition()->options->normalize($setup->options, false);
    }

    public function start(GameSetup $setup, GameServices $services): Game
    {
        return new self($setup->options['initial'], $this->name, $this->capabilities);
    }

    public function restore(GameSetup $setup, array $state, GameServices $services): Game
    {
        if (count($state) !== 1 || !is_int($state['value'] ?? null)) {
            throw new InvalidArgumentException('Invalid counter state.');
        }

        return new self($state['value'], $this->name, $this->capabilities);
    }

    public function view(Viewer $viewer): GameView
    {
        return new GameView(
            'Counter',
            'counting',
            GameStatus::Active,
            ['Value: ' . $this->value],
            $viewer->playerId === null ? [] : [new ActionDefinition(
                'add',
                'Add a number',
                new InputSchema(new Field('amount', 'Amount', InputType::Integer, default: 1))
            )]
        );
    }

    public function act(GameCommand $command): void
    {
        $action = $this->view(new Viewer($command->actor))->action($command->action);
        $arguments = $action->input->normalize($command->arguments);
        $this->value += $arguments['amount'];
    }

    public function snapshot(): array
    {
        return ['value' => $this->value];
    }
}
