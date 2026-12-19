<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Fixtures;

use DomainException;
use InvalidArgumentException;
use P5ych0\CardGames\Game\ActionDefinition;
use P5ych0\CardGames\Game\ChipBalance;
use P5ych0\CardGames\Game\Game;
use P5ych0\CardGames\Game\GameCommand;
use P5ych0\CardGames\Game\GameResult;
use P5ych0\CardGames\Game\GameSettlement;
use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Game\GameStatus;
use P5ych0\CardGames\Game\GameView;
use P5ych0\CardGames\Game\HandlesCancellation;
use P5ych0\CardGames\Game\HandlesTimeout;
use P5ych0\CardGames\Game\ProvidesSettlement;
use P5ych0\CardGames\Game\RefundableBeforePlay;
use P5ych0\CardGames\Game\RoundProgress;
use P5ych0\CardGames\Game\Score;
use P5ych0\CardGames\Game\ScoreValue;
use P5ych0\CardGames\Game\Viewer;
use P5ych0\CardGames\Runtime\GameServices;
use P5ych0\CardGames\Support\Validate;

/** Custom rules exercise the host without tying lifecycle policy to a bundled game. */
final class LifecycleGame implements Game, HandlesTimeout, HandlesCancellation, ProvidesSettlement, RefundableBeforePlay
{
    public function __construct(private readonly GameSetup $setup, private readonly GameServices $services,
        private int $turns = 0, private bool $finished = false, private ?string $timedOut = null, private ?int $deadline = null)
    {
    }

    public function view(Viewer $viewer): GameView
    {
        return new GameView('Lifecycle', $this->finished ? 'result' : 'play',
            $this->finished ? GameStatus::Finished : GameStatus::Active, ['Turns: ' . $this->turns],
            $viewer->playerId === null || $this->finished ? [] : [new ActionDefinition('play', 'Play'), new ActionDefinition('next', 'Next')],
            scores: $this->scores(), result: $this->finished ? new GameResult('policy-complete', 'Resolved by the model.') : null,
            round: new RoundProgress($this->turns + 1, $this->finished ? [] : ['p1', 'p2'], !$this->finished));
    }

    public function act(GameCommand $command): void
    {
        ++$this->turns;
    }

    public function timeout(string $playerId, int $deadline): void
    {
        $this->timedOut = $playerId;
        $this->deadline = $deadline;
        $this->resolve();
    }

    public function cancel(): void
    {
        $this->resolve();
    }

    public function canRefundOriginalContributions(): bool
    {
        return !$this->finished && $this->turns === 0;
    }

    private function resolve(): void
    {
        ++$this->turns;
        $this->services->random->integer(1, 100);
        $this->finished = $this->setup->options['policy'] === 'finish';
        if ($this->setup->options['policy'] === 'fail') {
            throw new DomainException('Rejected policy after mutation.');
        }
        if ($this->setup->options['policy'] === 'corrupt') {
            $this->turns = -1;
        }
    }

    private function scores(): array
    {
        return [new Score('p1', 'First', 'match', ['Contract' => new ScoreValue(7, 3)]),
            new Score('p2', 'Second', 'match', ['Penalty' => new ScoreValue(-1, 2)])];
    }

    public function settlement(): GameSettlement
    {
        $stack = $this->setup->options['stack'];

        return new GameSettlement('policy-complete', ['p1' => new ChipBalance($stack, $stack - 10),
            'p2' => new ChipBalance($stack, $stack + 10)], scores: $this->scores());
    }

    public function snapshot(): array
    {
        return ['turns' => $this->turns, 'finished' => $this->finished, 'timed_out' => $this->timedOut, 'deadline' => $this->deadline];
    }

    public static function restore(GameSetup $setup, GameServices $services, array $state): self
    {
        Validate::keys($state, ['turns', 'finished', 'timed_out', 'deadline']);
        if (!is_int($state['turns']) || $state['turns'] < 0 || !is_bool($state['finished'])) {
            throw new InvalidArgumentException('Invalid lifecycle fixture state.');
        }
        if ($state['timed_out'] !== null) {
            $setup->player($state['timed_out']);
        }

        return new self($setup, $services, $state['turns'], $state['finished'], $state['timed_out'], $state['deadline']);
    }
}
