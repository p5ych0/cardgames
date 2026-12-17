<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Examples\Trainer;

use DomainException;
use InvalidArgumentException;
use P5ych0\CardDeck\Cards\Card;
use P5ych0\CardDeck\Cards\CardInstance;
use P5ych0\CardDeck\Cards\StandardDeck;
use P5ych0\CardDeck\Game\Deal;
use P5ych0\CardDeck\Shufflers\ShuffleStrategy;
use P5ych0\CardDeck\Shufflers\UniformShuffle;
use P5ych0\CardGames\Game\Game;
use P5ych0\CardGames\Game\GameView;

final class TrainerGame implements Game
{
    private const int PLAYERS = 3;
    private const int ROUNDS = 5;
    private const int CARDS_PER_ROUND = 2;
    private const int TALON_SIZE = 2;

    private function __construct(private readonly Deal $deal, private readonly int $seat)
    {
        self::requireSeat($seat);
        $this->requireTrainingDeal();
    }

    private function __clone(): void
    {
    }

    public static function start(int $seat, ShuffleStrategy $shuffle = new UniformShuffle()): self
    {
        self::requireSeat($seat);
        $deal = Deal::start(StandardDeck::cards32(), self::PLAYERS, $shuffle);
        $deal->reserve(self::TALON_SIZE);

        return new self($deal, $seat);
    }

    public function act(string $action, array $arguments = []): void
    {
        if (!in_array($action, ['deal', 'finish'], true) || $arguments !== []) {
            throw new InvalidArgumentException('Use deal or finish without additional arguments.');
        }
        if ($this->isComplete()) {
            throw new DomainException('This deal is complete. Start a new session to practise again.');
        }
        do {
            $this->deal->dealRound(self::CARDS_PER_ROUND);
        } while ($action === 'finish' && !$this->isComplete());
    }

    public function view(): GameView
    {
        $counts = [];
        for ($seat = 0; $seat < self::PLAYERS; ++$seat) {
            $counts[] = count($this->deal->hand($seat));
        }
        $hand = array_map(static fn (CardInstance $card): string => $card->card->code, $this->deal->hand($this->seat));

        return new GameView('Deal trainer', [
            'Seat: ' . ($this->seat + 1) . ' of ' . self::PLAYERS,
            'Round: ' . $this->roundsDealt() . '/' . self::ROUNDS,
            'Hands: ' . implode(' / ', $counts),
            'Stock: ' . $this->deal->remaining() . ' | Talon: ' . count($this->deal->talon()),
            'Your hand: ' . ($hand === [] ? '(empty)' : implode(' ', $hand)),
        ], $this->isComplete() ? [] : ['deal' => 'Deal the next round', 'finish' => 'Finish dealing'], $this->isComplete());
    }

    public function snapshot(): array
    {
        return ['version' => 1, 'selected_seat' => $this->seat, 'deal' => $this->deal->snapshot()];
    }

    public static function restore(array $state): self
    {
        if (count($state) !== 3 || ($state['version'] ?? null) !== 1
            || !is_int($state['selected_seat'] ?? null) || !is_array($state['deal'] ?? null)
        ) {
            throw new InvalidArgumentException('Invalid trainer checkpoint.');
        }

        return new self(Deal::restore($state['deal']), $state['selected_seat']);
    }

    private function isComplete(): bool
    {
        return $this->roundsDealt() === self::ROUNDS;
    }

    private function roundsDealt(): int
    {
        return intdiv(count($this->deal->hand(0)), self::CARDS_PER_ROUND);
    }

    private static function requireSeat(int $seat): void
    {
        if ($seat < 0 || $seat >= self::PLAYERS) {
            throw new InvalidArgumentException('Choose seat 1, 2 or 3.');
        }
    }

    private function requireTrainingDeal(): void
    {
        $state = $this->deal->snapshot();
        $cards = array_map(static fn (Card $card): array => $card->toArray(), StandardDeck::cards32());
        $counts = array_map('count', $state['hands']);
        $handSize = $counts[0];
        if ($state['deck']['cards'] !== $cards || count($counts) !== self::PLAYERS
            || count($state['talon']) !== self::TALON_SIZE || $state['deck']['discarded'] !== []
            || $counts !== array_fill(0, self::PLAYERS, $handSize)
            || $handSize > self::ROUNDS * self::CARDS_PER_ROUND || $handSize % self::CARDS_PER_ROUND !== 0
        ) {
            throw new InvalidArgumentException('Checkpoint does not describe a 3 x 10 + 2 training deal.');
        }
    }
}
