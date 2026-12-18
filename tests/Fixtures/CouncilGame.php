<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Fixtures;

use InvalidArgumentException;
use P5ych0\CardGames\Game\ActionDefinition;
use P5ych0\CardGames\Game\Game;
use P5ych0\CardGames\Game\GameCommand;
use P5ych0\CardGames\Game\GameResult;
use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Game\GameStatus;
use P5ych0\CardGames\Game\GameView;
use P5ych0\CardGames\Game\Score;
use P5ych0\CardGames\Game\ScoreValue;
use P5ych0\CardGames\Game\Viewer;
use P5ych0\CardGames\Input\Field;
use P5ych0\CardGames\Input\InputSchema;
use P5ych0\CardGames\Input\InputType;
use P5ych0\CardGames\Runtime\GameServices;
use P5ych0\CardGames\Support\Validate;

final class CouncilGame implements Game
{
    public function __construct(
        private readonly GameSetup $setup,
        private readonly GameServices $services,
        private int $bid = 0,
        private ?int $deadline = null,
        private ?string $winner = null,
    ) {
    }

    public function view(Viewer $viewer): GameView
    {
        $actions = [];
        if ($this->winner !== null) {
            $loser = $this->winner === 'sun' ? 'moon' : 'sun';

            return new GameView('Council', 'result', GameStatus::Finished, ['Bid: ' . $this->bid], scores: [
                new Score('sun', 'Sun team', 'match', ['Penalties' => new ScoreValue(-1, 2)]),
                new Score('moon', 'Moon team', 'match', ['Contract' => new ScoreValue(7, 3)]),
            ], result: new GameResult(
                'contract-resolved',
                'The model resolved the challenge.',
                [$this->winner],
                [$loser],
                [[$this->winner], [$loser]],
                ['main-pot' => [$this->winner], 'bonus-pot' => [$loser]]
            ));
        }
        $captain = $this->setup->players[0]->id;
        $challenger = $this->setup->players[1]->id;
        if ($this->bid === 0 && $viewer->playerId === $captain) {
            $actions[] = new ActionDefinition(
                'bid',
                'Declare a bid',
                new InputSchema(new Field('amount', 'Bid amount', InputType::Integer, minimum: 1, maximum: 7))
            );
        } elseif ($this->deadline !== null && $this->services->clock->now() < $this->deadline && $viewer->playerId === $challenger) {
            $actions = [new ActionDefinition('challenge', 'Interrupt the captain'), new ActionDefinition('accept', 'Accept the bid')];
        } elseif ($this->deadline !== null && $this->services->clock->now() >= $this->deadline && $viewer->playerId === $captain) {
            $actions[] = new ActionDefinition('timeout', 'Claim the expired response window');
        }

        return new GameView(
            'Council',
            $this->bid === 0 ? 'bidding' : 'response',
            $actions === [] ? GameStatus::Waiting : GameStatus::Active,
            ['Bid: ' . $this->bid, 'Deadline: ' . ($this->deadline ?? 'none')],
            $actions
        );
    }

    public function act(GameCommand $command): void
    {
        $action = $this->view(new Viewer($command->actor))->action($command->action);
        $values = $action->input->normalize($command->arguments);
        if ($command->action === 'bid') {
            $this->bid = $values['amount'];
            $this->deadline = $this->services->clock->now() + 30;
        } else {
            $this->winner = $command->action === 'challenge' ? 'moon' : 'sun';
        }
    }

    public function snapshot(): array
    {
        return ['bid' => $this->bid, 'deadline' => $this->deadline, 'winner' => $this->winner];
    }

    public static function restore(GameSetup $setup, array $state, GameServices $services): self
    {
        Validate::keys($state, ['bid', 'deadline', 'winner']);
        if (!is_int($state['bid']) || $state['bid'] < 0 || $state['bid'] > 7
            || ($state['bid'] === 0 && ($state['deadline'] !== null || $state['winner'] !== null))
            || ($state['bid'] > 0 && !is_int($state['deadline']))
            || !in_array($state['winner'], [null, 'sun', 'moon'], true)
        ) {
            throw new InvalidArgumentException('Invalid council state.');
        }

        return new self($setup, $services, $state['bid'], $state['deadline'], $state['winner']);
    }
}
