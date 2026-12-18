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
use P5ych0\CardGames\Runtime\StreamShuffle;
use P5ych0\CardGames\Support\Validate;

final class DraftGame implements Game
{
    public function __construct(
        private readonly GameSetup $setup,
        private readonly GameServices $services,
        private readonly DraftTable $table,
        private int $round = 1,
        private array $commitments = [],
    ) {
    }

    public function view(Viewer $viewer): GameView
    {
        $complete = count($this->commitments) === count($this->setup->players);
        $finished = $complete && $this->round === 2;
        $lines = ['Round: ' . $this->round, 'Committed: ' . count($this->commitments) . '/' . count($this->setup->players)];
        foreach ($this->setup->players as $player) {
            if ($viewer->playerId !== null && $player->id !== $viewer->playerId) {
                $lines[] = $player->id . ' visible: ' . $this->table->faces($player->id);
            }
            if ($complete) {
                $lines[] = $player->id . ' revealed: ' . $this->table->selected($player->id, $this->commitments[$player->id])->card->name;
            }
        }
        $actions = $this->actions($viewer, $complete, $finished);
        $status = $finished ? GameStatus::Finished : ($complete || $actions === [] ? GameStatus::Waiting : GameStatus::Active);

        return new GameView(
            'Garden draft',
            $complete ? 'round-complete' : 'commit',
            $status,
            $lines,
            $actions,
            [new Score('crew', 'Shared harvest', 'match', ['Rounds' => new ScoreValue($this->round - 1 + (int) $complete)])],
            $finished ? new GameResult(
                'cooperative-success',
                'Everyone completed both selections.',
                array_column($this->setup->players, 'id')
            ) : null
        );
    }

    private function actions(Viewer $viewer, bool $complete, bool $finished): array
    {
        $actions = [];
        if ($viewer->playerId !== null && !$finished) {
            if ($complete) {
                $actions[] = new ActionDefinition('next', 'Start round two', new InputSchema(
                    new Field(
                        'shuffle',
                        'Next shuffle',
                        InputType::Choice,
                        default: 'stream',
                        choices: ['stream' => 'Saved random stream', 'reverse' => 'Custom reverse strategy']
                    )
                ));
            } elseif (!isset($this->commitments[$viewer->playerId])) {
                $actions[] = new ActionDefinition('choose', 'Commit a hidden slot', new InputSchema(
                    new Field('slot', 'Your hidden slot', InputType::Choice, choices: $this->table->slots($viewer->playerId))
                ));
                if ($viewer->playerId === $this->setup->players[0]->id && !$this->table->supplied) {
                    $actions[] = new ActionDefinition('supply', 'Transfer a wild card and add a new event');
                }
            }
        }

        return $actions;
    }

    public function act(GameCommand $command): void
    {
        $action = $this->view(new Viewer($command->actor))->action($command->action);
        $values = $action->input->normalize($command->arguments);
        if ($command->action === 'choose') {
            $this->commitments[$command->actor] = $values['slot'];
        } elseif ($command->action === 'supply') {
            $this->table->supply();
        } else {
            $this->table->deal($values['shuffle'] === 'reverse' ? new ReverseShuffle() : new StreamShuffle($this->services->random));
            ++$this->round;
            $this->commitments = [];
        }
    }

    public function snapshot(): array
    {
        return ['round' => $this->round, 'commitments' => $this->commitments, 'table' => $this->table->snapshot()];
    }

    public static function restore(GameSetup $setup, array $state, GameServices $services): self
    {
        Validate::keys($state, ['round', 'commitments', 'table']);
        if (!in_array($state['round'], [1, 2], true) || !is_array($state['commitments']) || !is_array($state['table'])) {
            throw new InvalidArgumentException('Invalid draft state.');
        }
        $table = DraftTable::restore($setup, $state['table']);
        foreach ($state['commitments'] as $player => $slot) {
            if (!is_string($player) || !is_string($slot)) {
                throw new InvalidArgumentException('Invalid saved commitment.');
            }
            $setup->player($player);
            $table->selected($player, $slot);
        }

        return new self($setup, $services, $table, $state['round'], $state['commitments']);
    }
}
