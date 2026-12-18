<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Fixtures;

use InvalidArgumentException;
use P5ych0\CardGames\Game\ActionDefinition;
use P5ych0\CardGames\Game\Game;
use P5ych0\CardGames\Game\GameCommand;
use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Game\GameStatus;
use P5ych0\CardGames\Game\GameView;
use P5ych0\CardGames\Game\Viewer;
use P5ych0\CardGames\Input\Field;
use P5ych0\CardGames\Input\InputSchema;
use P5ych0\CardGames\Input\InputType;
use P5ych0\CardGames\Support\Validate;

final class ScoringGame implements Game
{
    public function __construct(
        private readonly GameSetup $setup,
        private int $round = 1,
        private array $turns = [],
        private array $history = [],
        private ?array $final = null,
    ) {
    }

    public function view(Viewer $viewer): GameView
    {
        $phase = $this->phase();
        $actions = [];
        if ($phase === 'playing' && $viewer->playerId === $this->order($this->round)[count($this->turns)]) {
            $actions[] = new ActionDefinition('claim', 'Record this turn', self::turnInput());
        } elseif ($viewer->playerId === $this->setup->players[0]->id) {
            $actions = match ($phase) {
                'round-review' => [new ActionDefinition('settle', 'Apply the round score and bonus')],
                'between-rounds' => [new ActionDefinition('next', 'Start the next round')],
                'final-review' => [new ActionDefinition('finalize', 'Apply the final adjustment and decide the result')],
                default => [],
            };
        }
        $status = $this->final !== null ? GameStatus::Finished : ($phase === 'playing' ? GameStatus::Active : GameStatus::Waiting);

        return new GameView(
            'Custom scoring',
            $phase,
            $status,
            ['Round: ' . $this->round . '/' . $this->setup->options['rounds']],
            $actions,
            ScoringRules::views($this->setup, $this->round, $this->turns, $this->history, $this->final),
            $this->final === null ? null : ScoringRules::result($this->final, $this->history[$this->round - 1]['scores'])
        );
    }

    public function act(GameCommand $command): void
    {
        $values = $this->view(new Viewer($command->actor))->action($command->action)->input->normalize($command->arguments);
        switch ($command->action) {
            case 'claim':
                $this->turns[] = ['actor' => $command->actor, ...$values];
                break;
            case 'settle':
                $this->history[] = ['turns' => $this->turns, 'scores' => ScoringRules::round($this->turns, $this->setup->options['factor'])];
                break;
            case 'next':
                ++$this->round;
                $this->turns = [];
                break;
            case 'finalize':
                $this->final = ScoringRules::finalScores($this->setup, $this->history);
                break;
        }
    }

    public function snapshot(): array
    {
        return ['round' => $this->round, 'turns' => $this->turns, 'history' => $this->history, 'final' => $this->final];
    }

    public static function restore(GameSetup $setup, array $state): self
    {
        Validate::keys($state, ['round', 'turns', 'history', 'final']);
        if (!is_int($state['round']) || $state['round'] < 1 || $state['round'] > $setup->options['rounds']
            || !is_array($state['turns']) || !is_array($state['history']) || !array_is_list($state['history'])
            || ($state['final'] !== null && !is_array($state['final']))
            || !in_array(count($state['history']), [$state['round'] - 1, $state['round']], true)
        ) {
            throw new InvalidArgumentException('Invalid scoring state.');
        }
        $game = new self($setup, $state['round'], $state['turns'], $state['history'], $state['final']);
        $game->validateTurns($state['turns'], $state['round']);
        foreach ($state['history'] as $index => $round) {
            if (!is_array($round)) {
                throw new InvalidArgumentException('Invalid round history.');
            }
            Validate::keys($round, ['turns', 'scores']);
            if (!is_array($round['turns']) || count($round['turns']) !== 2) {
                throw new InvalidArgumentException('Only complete rounds may be settled.');
            }
            $game->validateTurns($round['turns'], $index + 1);
            if ($round['scores'] !== ScoringRules::round($round['turns'], $setup->options['factor'])) {
                throw new InvalidArgumentException('Saved scores do not match this model\'s rules.');
            }
        }
        if (count($state['history']) === $state['round'] && $state['turns'] !== $state['history'][$state['round'] - 1]['turns']) {
            throw new InvalidArgumentException('The settled round must match its turns.');
        }
        if ($state['final'] !== null && ($state['round'] !== $setup->options['rounds'] || count($state['history']) !== $state['round']
            || $state['final'] !== ScoringRules::finalScores($setup, $state['history']))) {
            throw new InvalidArgumentException('Invalid final score.');
        }

        return $game;
    }

    private static function turnInput(): InputSchema
    {
        return new InputSchema(
            new Field('gain', 'Gain', InputType::Integer, minimum: 0, maximum: 9),
            new Field('penalty', 'Penalty', InputType::Integer, default: 0, minimum: 0, maximum: 3)
        );
    }

    private function phase(): string
    {
        return match (true) {
            $this->final !== null => 'finished',
            count($this->turns) < 2 => 'playing',
            count($this->history) < $this->round => 'round-review',
            $this->round < $this->setup->options['rounds'] => 'between-rounds',
            default => 'final-review',
        };
    }

    private function order(int $round): array
    {
        $players = array_column($this->setup->players, 'id');

        return $round % 2 === 1 ? array_reverse($players) : $players;
    }

    private function validateTurns(array $turns, int $round): void
    {
        if (!array_is_list($turns) || count($turns) > 2) {
            throw new InvalidArgumentException('Invalid turn list.');
        }
        foreach ($turns as $index => $turn) {
            if (!is_array($turn)) {
                throw new InvalidArgumentException('Invalid turn.');
            }
            Validate::keys($turn, ['actor', 'gain', 'penalty']);
            if ($turn['actor'] !== $this->order($round)[$index]) {
                throw new InvalidArgumentException('Invalid turn order.');
            }
            self::turnInput()->normalize(['gain' => $turn['gain'], 'penalty' => $turn['penalty']], false);
        }
    }
}
