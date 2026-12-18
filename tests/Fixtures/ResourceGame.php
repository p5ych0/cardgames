<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Fixtures;

use DomainException;
use P5ych0\CardDeck\Deck;
use P5ych0\CardGames\Components\ChipLedger;
use P5ych0\CardGames\Components\Dice;
use P5ych0\CardGames\Game\ActionDefinition;
use P5ych0\CardGames\Game\Game;
use P5ych0\CardGames\Game\GameCommand;
use P5ych0\CardGames\Game\GameResult;
use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Game\GameStatus;
use P5ych0\CardGames\Game\GameView;
use P5ych0\CardGames\Game\Viewer;
use P5ych0\CardGames\Input\Field;
use P5ych0\CardGames\Input\InputSchema;
use P5ych0\CardGames\Input\InputType;
use P5ych0\CardGames\Runtime\GameServices;
use P5ych0\CardGames\Runtime\StreamShuffle;

final class ResourceGame implements Game
{
    public function __construct(private GameSetup $setup, private GameServices $services, private Deck $deck, private ChipLedger $chips, private array $rolls)
    {
    }

    public function view(Viewer $viewer): GameView
    {
        $done = $this->deck->isEmpty();
        $actions = $done || $viewer->playerId === null ? [] : [new ActionDefinition(
            'cast',
            'Spend energy, roll dice and draw a spell',
            new InputSchema(new Field('reject', 'Simulate a failed effect', InputType::Boolean, default: false))
        )];

        return new GameView(
            'Resource composition fixture',
            $done ? 'finished' : 'casting',
            $done ? GameStatus::Finished : GameStatus::Active,
            ['Energy: ' . $this->chips->balance('energy')],
            $actions,
            result: $done ? new GameResult('completed', 'All spells resolved.') : null
        );
    }

    public function act(GameCommand $command): void
    {
        $this->setup->player($command->actor);
        $arguments = $this->view(new Viewer($command->actor))->action($command->action)->input->normalize($command->arguments);
        $this->chips->transfer('energy', 'spent', 2);
        $this->rolls[] = (new Dice($this->services->random))->roll(6, 2);
        $this->deck->shuffle(new StreamShuffle($this->services->random));
        $this->deck->draw();
        if ($arguments['reject']) {
            throw new DomainException('The effect was rejected after using all three resources.');
        }
    }

    public function snapshot(): array
    {
        return ['deck' => $this->deck->snapshot(), 'chips' => $this->chips->snapshot(), 'rolls' => $this->rolls];
    }
}
