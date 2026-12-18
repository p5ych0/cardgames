<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Fixtures;

use InvalidArgumentException;
use P5ych0\CardDeck\Cards\Card;
use P5ych0\CardDeck\Cards\CardInstance;
use P5ych0\CardDeck\Cards\CardSet;
use P5ych0\CardDeck\Deck;
use P5ych0\CardDeck\Shufflers\ShuffleStrategy;
use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Runtime\GameServices;
use P5ych0\CardGames\Runtime\StreamShuffle;
use P5ych0\CardGames\Support\Validate;

/** The model, not the host, owns zones, card composition and cross-deck identity checks. */
final class DraftTable
{
    private function __construct(
        private readonly GameSetup $setup,
        private readonly Deck $main,
        private readonly Deck $reserve,
        private array $hands = [],
        public bool $supplied = false,
    ) {
    }

    public static function start(GameSetup $setup, GameServices $services): self
    {
        $table = new self(
            $setup,
            Deck::from(CardSet::repeat(self::catalog(), $setup->options['packs'])),
            Deck::from([new Card('wild', 'Wild'), new Card('wild', 'Wild')])
        );
        $table->deal(new StreamShuffle($services->random));

        return $table;
    }

    public static function catalog(): array
    {
        return [new Card('seed', 'Seed'), new Card('water', 'Water'), new Card('sun', 'Sun')];
    }

    public function deal(ShuffleStrategy $shuffle): void
    {
        $this->main->restoreInitial();
        $this->main->shuffle($shuffle);
        $this->hands = [];
        foreach ($this->setup->players as $seat => $player) {
            $this->hands[$player->id] = array_column($this->main->drawMany($seat === 0 ? 2 : 1), 'id');
        }
    }

    public function supply(): void
    {
        $this->reserve->transferTo($this->main, $this->reserve->draw());
        $this->main->add([new Card('event', 'Rain event')]);
        $this->supplied = true;
    }

    /** Slot names intentionally reveal neither faces nor physical identities. */
    public function slots(string $player): array
    {
        $slots = [];
        foreach ($this->hands[$player] as $index => $id) {
            $slots['slot' . ($index + 1)] = 'Unknown card ' . ($index + 1);
        }

        return $slots;
    }

    public function faces(string $player): string
    {
        $cards = $this->main->inPlay();

        return implode(', ', array_map(static fn (int $id): string => $cards[$id]->card->name, $this->hands[$player]));
    }

    public function selected(string $player, string $slot): CardInstance
    {
        $position = array_search($slot, array_keys($this->slots($player)), true);
        if ($position === false) {
            throw new InvalidArgumentException('Invalid saved selection.');
        }

        return $this->main->inPlay()[$this->hands[$player][$position]];
    }

    public function snapshot(): array
    {
        return ['main' => $this->main->snapshot(), 'reserve' => $this->reserve->snapshot(),
            'hands' => $this->hands, 'supplied' => $this->supplied];
    }

    public static function restore(GameSetup $setup, array $state): self
    {
        Validate::keys($state, ['main', 'reserve', 'hands', 'supplied']);
        if (!is_array($state['main']) || !is_array($state['reserve']) || !is_array($state['hands']) || !is_bool($state['supplied'])) {
            throw new InvalidArgumentException('Invalid garden table.');
        }
        $table = new self($setup, Deck::restore($state['main']), Deck::restore($state['reserve']), $state['hands'], $state['supplied']);
        $table->validate();

        return $table;
    }

    private function validate(): void
    {
        $main = $this->main->snapshot();
        $reserve = $this->reserve->snapshot();
        $ids = [...array_values($main['physical_ids']), ...array_values($reserve['physical_ids'])];
        $expected = CardSet::repeat(self::catalog(), $this->setup->options['packs']);
        if ($this->supplied) {
            $expected = [...$expected, new Card('wild', 'Wild'), new Card('event', 'Rain event')];
        }
        $expected = array_map(static fn (Card $card): array => $card->toArray(), $expected);
        if (array_values($main['cards']) !== $expected
            || array_values($reserve['cards']) !== array_fill(0, $this->supplied ? 1 : 2, (new Card('wild', 'Wild'))->toArray())
            || count(array_unique($ids)) !== count($ids) || $main['discarded'] !== []
            || $reserve['in_play'] !== [] || $reserve['discarded'] !== []
            || array_keys($this->hands) !== array_column($this->setup->players, 'id')
        ) {
            throw new InvalidArgumentException('Invalid catalog, card ownership or roster.');
        }
        $owned = [];
        foreach ($this->setup->players as $seat => $player) {
            $hand = $this->hands[$player->id];
            if (!is_array($hand) || !array_is_list($hand) || count($hand) !== ($seat === 0 ? 2 : 1)) {
                throw new InvalidArgumentException('Invalid asymmetric deal.');
            }
            foreach ($hand as $id) {
                if (!is_int($id)) {
                    throw new InvalidArgumentException('Invalid hand reference.');
                }
                $owned[] = $id;
            }
        }
        $inPlay = $main['in_play'];
        sort($owned);
        sort($inPlay);
        if ($owned !== $inPlay) {
            throw new InvalidArgumentException('Hands must partition the cards in play.');
        }
    }
}
