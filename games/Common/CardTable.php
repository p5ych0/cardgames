<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\Common;

use DomainException;
use P5ych0\CardDeck\Cards\Card;
use P5ych0\CardDeck\Deck;
use P5ych0\CardDeck\Shufflers\ShuffleStrategy;
use P5ych0\CardGames\Runtime\RandomStream;
use P5ych0\CardGames\Runtime\StreamShuffle;
use P5ych0\CardGames\Support\Validate;

/** Physical ownership stays in CardDeck; model zones partition its in-play pile. */
final class CardTable
{
    private array $catalog;

    private function __construct(public readonly Deck $deck, private array $zones)
    {
        $this->catalog = $deck->snapshot()['cards'];
    }

    public static function create(array $cards, array $zones, RandomStream|ShuffleStrategy $random): self
    {
        $table = self::unshuffled($cards, $zones);
        $table->reset($random);

        return $table;
    }

    public static function unshuffled(array $cards, array $zones): self
    {
        return new self(Deck::from($cards), array_fill_keys($zones, []));
    }

    public static function restore(array $state, array $cards, array $zones): self
    {
        Validate::keys($state, ['deck', 'zones']);
        State::require(is_array($state['deck']) && is_array($state['zones']));
        State::require(isset($state['deck']['physical_ids'], $state['deck']['next_id']));
        $deck = Deck::restore($state['deck']);
        $actual = array_values($deck->snapshot()['cards']);
        $expected = array_map(static fn (Card $card): array => $card->toArray(), $cards);
        sort($actual);
        sort($expected);
        State::require($actual === $expected);
        Validate::keys($state['zones'], $zones);
        $assigned = [];
        foreach ($state['zones'] as $ids) {
            State::require(is_array($ids) && array_is_list($ids));
            foreach ($ids as $id) {
                State::require(is_int($id) && isset($deck->inPlay()[$id]) && !isset($assigned[$id]));
                $assigned[$id] = true;
            }
        }
        State::require(count($assigned) === count($deck->inPlay()));

        return new self($deck, $state['zones']);
    }

    public function reset(RandomStream|ShuffleStrategy $random): void
    {
        $this->collect();
        $this->deck->shuffle($random instanceof RandomStream ? new StreamShuffle($random) : $random);
    }

    public function collect(): void
    {
        $this->deck->restoreInitial();
        $this->zones = array_fill_keys(array_keys($this->zones), []);
    }

    public function ids(string $zone): array
    {
        return $this->zones[$zone] ?? throw new DomainException('Unknown card zone.');
    }

    public function code(int $id): string
    {
        return $this->catalog[$id]['code'] ?? throw new DomainException('Unknown card.');
    }

    public function codes(string $zone): array
    {
        return array_map($this->code(...), $this->ids($zone));
    }

    public function draw(string $zone, int $count = 1): void
    {
        $this->ids($zone);
        foreach ($this->deck->drawMany($count) as $card) {
            $this->zones[$zone][] = $card->id;
        }
    }

    public function move(int $id, string $from, string $to): void
    {
        $index = array_search($id, $this->ids($from), true);
        $this->ids($to);
        if ($index === false || $from === $to) {
            throw new DomainException('Card is not available in that zone.');
        }
        array_splice($this->zones[$from], $index, 1);
        $this->zones[$to][] = $id;
    }

    public function moveAll(string $from, string $to): void
    {
        foreach ($this->ids($from) as $id) {
            $this->move($id, $from, $to);
        }
    }

    public function discard(string $zone): void
    {
        $cards = $this->deck->inPlay();
        $this->deck->discard(...array_map(static fn (int $id): mixed => $cards[$id], $this->ids($zone)));
        $this->zones[$zone] = [];
    }

    public function choices(string $zone, ?array $allowed = null): array
    {
        $choices = [];
        foreach ($this->ids($zone) as $id) {
            if ($allowed === null || in_array($id, $allowed, true)) {
                $choices['c' . $id] = $this->code($id) . ' (' . $this->catalog[$id]['name'] . ')';
            }
        }

        return $choices;
    }

    public function select(string $value, string $zone): int
    {
        if (preg_match('/\Ac(?:0|[1-9][0-9]*)\z/', $value) !== 1 || !in_array((int) substr($value, 1), $this->ids($zone), true)) {
            throw new DomainException('Choose an available card.');
        }

        return (int) substr($value, 1);
    }

    public function snapshot(): array
    {
        return ['deck' => $this->deck->snapshot(), 'zones' => $this->zones];
    }
}
