<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\Common;

use DomainException;
use P5ych0\CardDeck\Cards\Card;
use P5ych0\CardDeck\Deck;
use P5ych0\CardDeck\Shufflers\ShuffleStrategy;
use P5ych0\CardGames\Components\DealingPack;
use P5ych0\CardGames\Runtime\RandomStream;
use P5ych0\CardGames\Runtime\StreamShuffle;
use P5ych0\CardGames\Support\Validate;

/** Physical ownership stays in CardDeck; model zones partition its in-play pile. */
final class CardTable implements DealingPack
{
    private array $catalog;
    private bool $mutating = false;

    private function __construct(private Deck $deck, private array $zones)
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
        $this->shuffleCandidate($random instanceof RandomStream ? new StreamShuffle($random) : $random, true);
    }

    public function collect(): void
    {
        $this->requireIdle();
        $candidate = Deck::restore($this->deck->snapshot());
        $candidate->restoreInitial();
        $this->replace($candidate, array_fill_keys(array_keys($this->zones), []));
    }

    private function replace(Deck $candidate, array $zones): void
    {
        $catalog = $candidate->snapshot()['cards'];
        $this->deck = $candidate;
        $this->zones = $zones;
        $this->catalog = $catalog;
    }

    public function shuffle(ShuffleStrategy $strategy): void
    {
        $this->shuffleCandidate($strategy, false);
    }

    private function shuffleCandidate(ShuffleStrategy $strategy, bool $collect): void
    {
        $this->requireIdle();
        $this->mutating = true;
        try {
            $candidate = Deck::restore($this->deck->snapshot());
            if ($collect) {
                $candidate->restoreInitial();
            }
            $candidate->shuffle($strategy);
            $this->replace($candidate, $collect ? array_fill_keys(array_keys($this->zones), []) : $this->zones);
        } finally {
            $this->mutating = false;
        }
    }

    private function requireIdle(): void
    {
        if ($this->mutating) {
            throw new DomainException('A card-table mutation is already in progress.');
        }
    }

    public function cutAt(int $count): void
    {
        $this->requireIdle();
        $this->deck->cutAt($count);
    }

    public function burn(): void
    {
        $this->requireIdle();
        $this->deck->burn();
    }

    public function stockIds(): array
    {
        return array_column($this->deck->stock(), 'id');
    }

    public function discardedIds(): array
    {
        return array_column($this->deck->discarded(), 'id');
    }

    public function inPlayCount(): int
    {
        return count($this->deck->inPlay());
    }

    public function remaining(): int
    {
        return count($this->deck);
    }

    public function isEmpty(): bool
    {
        return $this->deck->isEmpty();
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
        $this->requireIdle();
        $this->ids($zone);
        foreach ($this->deck->drawMany($count) as $card) {
            $this->zones[$zone][] = $card->id;
        }
    }

    public function move(int $id, string $from, string $to): void
    {
        $this->requireIdle();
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
        $this->requireIdle();
        foreach ($this->ids($from) as $id) {
            $this->move($id, $from, $to);
        }
    }

    public function discard(string $zone): void
    {
        $this->requireIdle();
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
