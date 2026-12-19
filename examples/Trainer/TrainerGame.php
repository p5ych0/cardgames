<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Examples\Trainer;

use DomainException;
use InvalidArgumentException;
use P5ych0\CardDeck\Cards\Card;
use P5ych0\CardDeck\Cards\CardInstance;
use P5ych0\CardDeck\Cards\StandardDeck;
use P5ych0\CardDeck\Deck;
use P5ych0\CardDeck\Game\Deal;
use P5ych0\CardGames\Game\ActionDefinition;
use P5ych0\CardGames\Game\Game;
use P5ych0\CardGames\Game\GameCommand;
use P5ych0\CardGames\Game\GameResult;
use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Game\GameStatus;
use P5ych0\CardGames\Game\GameView;
use P5ych0\CardGames\Game\RefundableBeforePlay;
use P5ych0\CardGames\Game\Score;
use P5ych0\CardGames\Game\ScoreValue;
use P5ych0\CardGames\Game\Viewer;
use P5ych0\CardGames\Runtime\GameServices;
use P5ych0\CardGames\Runtime\StreamShuffle;
use P5ych0\CardGames\Support\Validate;

final class TrainerGame implements Game, RefundableBeforePlay
{
    private function __construct(
        private readonly GameSetup $setup,
        private readonly GameServices $services,
        private Deal $deal,
        private int $handNumber = 1,
        private bool $paused = false,
        private bool $aborted = false,
    ) {
        $this->requireTrainingDeal();
    }

    public static function start(GameSetup $setup, GameServices $services): self
    {
        $deal = Deal::start(StandardDeck::cards32(), count($setup->players), new StreamShuffle($services->random));
        $deal->reserve(2);

        return new self($setup, $services, $deal);
    }

    public function canRefundOriginalContributions(): bool
    {
        return !$this->aborted && $this->handNumber === 1 && $this->deal->hand(0) === [];
    }

    public function act(GameCommand $command): void
    {
        $this->setup->player($command->actor);
        $action = $this->view(new Viewer($command->actor))->action($command->action);
        $action->input->normalize($command->arguments);
        switch ($command->action) {
            case 'pause': $this->paused = true; break;
            case 'resume': $this->paused = false; break;
            case 'abort': $this->aborted = true; $this->paused = false; break;
            case 'next': $this->nextHand(); break;
            case 'deal': $this->deal->dealRound(2); break;
            case 'finish':
                while (!$this->handComplete()) {
                    $this->deal->dealRound(2);
                }
                break;
            default: throw new DomainException('Unknown trainer action.');
        }
    }

    public function view(Viewer $viewer): GameView
    {
        $lines = ['Hand: ' . $this->handNumber . '/' . $this->setup->options['hands'],
            'Round: ' . intdiv(count($this->deal->hand(0)), 2) . '/5'];
        $counts = $scores = [];
        foreach ($this->setup->players as $seat => $player) {
            $counts[] = count($this->deal->hand($seat));
            $scores[] = new Score($player->id, $player->name, 'hand', ['Cards' => new ScoreValue($counts[$seat])]);
        }
        $lines[] = 'Hands: ' . implode(' / ', $counts);
        $lines[] = 'Stock: ' . $this->deal->remaining() . ' | Talon: ' . count($this->deal->talon());
        if ($viewer->playerId !== null) {
            $this->setup->player($viewer->playerId);
            $seat = array_search($viewer->playerId, array_map(static fn (Score $score): string => $score->subject, $scores), true);
            $codes = array_map(static fn (CardInstance $card): string => $card->card->code, $this->deal->hand($seat));
            $lines[] = 'Seat: ' . ($seat + 1) . ' of 3 (' . $viewer->playerId . ')';
            $lines[] = 'Your hand: ' . ($codes === [] ? '(empty)' : implode(' ', $codes));
        }
        $status = $this->status();
        $phase = $this->handComplete() ? 'hand-complete' : 'dealing';
        $result = match ($status) {
            GameStatus::Finished => new GameResult('practice-complete', 'All configured practice hands are complete.'),
            GameStatus::Aborted => new GameResult('aborted', 'The practice session was aborted.'),
            default => null,
        };
        $scores[] = new Score('practice', 'Practice', 'session', [
            'Completed hands' => new ScoreValue($this->handNumber - 1 + (int) $this->handComplete()),
        ]);

        return new GameView('Deal trainer', $phase, $status, $lines,
            $viewer->playerId === null ? [] : $this->actions(), $scores, $result);
    }

    public function snapshot(): array
    {
        return ['hand_number' => $this->handNumber, 'paused' => $this->paused, 'aborted' => $this->aborted,
            'deal' => $this->deal->snapshot()];
    }

    public static function restore(GameSetup $setup, array $state, GameServices $services): self
    {
        Validate::keys($state, ['hand_number', 'paused', 'aborted', 'deal']);
        if (!is_int($state['hand_number']) || !is_bool($state['paused']) || !is_bool($state['aborted'])
            || !is_array($state['deal']) || !isset($state['deal']['deck']['physical_ids'], $state['deal']['deck']['next_id'])) {
            throw new InvalidArgumentException('Invalid trainer checkpoint.');
        }

        return new self($setup, $services, Deal::restore($state['deal']), $state['hand_number'], $state['paused'], $state['aborted']);
    }

    private function handComplete(): bool
    {
        return count($this->deal->hand(0)) === 10;
    }

    private function status(): GameStatus
    {
        return match (true) {
            $this->aborted => GameStatus::Aborted,
            $this->handComplete() && $this->handNumber === $this->setup->options['hands'] => GameStatus::Finished,
            $this->paused => GameStatus::Paused,
            $this->handComplete() => GameStatus::Waiting,
            default => GameStatus::Active,
        };
    }

    private function actions(): array
    {
        if ($this->status()->isTerminal()) {
            return [];
        }
        if ($this->paused) {
            return [new ActionDefinition('resume', 'Resume practice'), new ActionDefinition('abort', 'Abort practice')];
        }
        $actions = $this->handComplete() ? [new ActionDefinition('next', 'Shuffle and start the next hand')]
            : [new ActionDefinition('deal', 'Deal the next round'), new ActionDefinition('finish', 'Finish this hand')];

        return [...$actions, new ActionDefinition('pause', 'Pause practice'), new ActionDefinition('abort', 'Abort practice')];
    }

    private function nextHand(): void
    {
        $deck = Deck::restore($this->deal->snapshot()['deck']);
        $deck->restoreInitial();
        $deck->shuffle(new StreamShuffle($this->services->random));
        $this->deal = Deal::restore(['version' => 1, 'deck' => $deck->snapshot(), 'hands' => [[], [], []], 'talon' => []]);
        $this->deal->reserve(2);
        ++$this->handNumber;
    }

    private function requireTrainingDeal(): void
    {
        $state = $this->deal->snapshot();
        $cards = array_map(static fn (Card $card): array => $card->toArray(), StandardDeck::cards32());
        $counts = array_map('count', $state['hands']);
        $size = $counts[0];
        if (count($this->setup->players) !== 3 || $state['deck']['cards'] !== $cards || count($counts) !== 3
            || count($state['talon']) !== 2 || $state['deck']['discarded'] !== []
            || $counts !== array_fill(0, 3, $size) || $size > 10 || $size % 2 !== 0
            || $this->handNumber < 1 || $this->handNumber > $this->setup->options['hands']
            || ($this->aborted && $size === 10 && $this->handNumber === $this->setup->options['hands'])
            || ($this->paused && ($this->aborted || ($size === 10 && $this->handNumber === $this->setup->options['hands'])))
        ) {
            throw new InvalidArgumentException('Checkpoint does not describe this training protocol.');
        }
    }
}
