<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Components;

use DomainException;
use InvalidArgumentException;
use P5ych0\CardDeck\Deck;
use P5ych0\CardGames\Runtime\RandomStream;
use P5ych0\CardGames\Runtime\ShuffleCatalog;
use P5ych0\CardGames\Support\Validate;

/** Saved dealer assignments and shuffle preferences; the model supplies each round's policy. */
final class Dealer
{
    public const string HOUSE = '@house';

    private array $choices;
    private array $rounds = [];

    public function __construct(array $players, public readonly ShuffleCatalog $shufflers = new ShuffleCatalog())
    {
        if (!array_is_list($players) || $players === [] || count(array_unique($players, SORT_REGULAR)) !== count($players)) {
            throw new InvalidArgumentException('A dealer needs a nonempty, unique player roster.');
        }
        foreach ($players as $id) {
            if (!is_string($id)) {
                throw new InvalidArgumentException('Dealer participants must have string identifiers.');
            }
            Validate::id($id);
        }
        $this->choices = array_fill_keys([...$players, self::HOUSE], '');
    }

    public function begin(string $seat, ?string $cutter, int $minimum, int $maximum): void
    {
        if ($this->rounds !== [] && $this->current()['phase'] !== 'dealt') {
            throw new DomainException('Finish the current deal before assigning its replacement.');
        }
        $round = ['seat' => $seat, 'cutter' => $cutter, 'minimum' => $minimum, 'maximum' => $maximum,
            'phase' => 'shuffle', 'shuffle' => '', 'cut' => null];
        $this->validateRound($round);
        $this->rounds[] = $round;
    }

    public function shuffle(Deck|DealingPack $deck, RandomStream $random, string $actor, string $type): void
    {
        $this->requireActor($actor, 'shuffle');
        $deck->shuffle($this->shufflers->create($type, count($this->rounds), $random));
        $this->choices[$actor] = $type;
        $index = array_key_last($this->rounds);
        $this->rounds[$index]['shuffle'] = $type;
        $this->rounds[$index]['phase'] = $this->current()['cutter'] === null ? 'deal' : 'cut';
    }

    public function cut(Deck|DealingPack $deck, string $actor, int $count): void
    {
        $this->requireActor($actor, 'cut');
        $round = $this->current();
        if ($count < $round['minimum'] || $count > $round['maximum']) {
            throw new InvalidArgumentException('The cut is outside this game model\'s limits.');
        }
        $deck->cutAt($count);
        $index = array_key_last($this->rounds);
        $this->rounds[$index]['cut'] = $count;
        $this->rounds[$index]['phase'] = 'deal';
    }

    public function complete(string $actor): void
    {
        $this->requireActor($actor, 'deal');
        $this->rounds[array_key_last($this->rounds)]['phase'] = 'dealt';
    }

    private function requireActor(string $actor, string $phase): void
    {
        $round = $this->current();
        $expected = $phase === 'cut' ? $round['cutter'] : $round['seat'];
        if ($round['phase'] !== $phase || $actor !== $expected) {
            throw new DomainException('Only the assigned participant can perform the current dealing step.');
        }
    }

    public function current(): array
    {
        if ($this->rounds === []) {
            throw new DomainException('No dealer has been assigned.');
        }

        return $this->rounds[array_key_last($this->rounds)];
    }

    public function previousChoice(string $seat): string
    {
        if (!array_key_exists($seat, $this->choices)) {
            throw new InvalidArgumentException('Unknown dealer.');
        }

        return $this->choices[$seat];
    }

    public function snapshot(): array
    {
        return ['choices' => $this->choices, 'rounds' => $this->rounds];
    }

    public static function restore(array $state, array $players, ShuffleCatalog $shufflers = new ShuffleCatalog()): self
    {
        Validate::keys($state, ['choices', 'rounds']);
        $dealer = new self($players, $shufflers);
        if (!is_array($state['rounds']) || !array_is_list($state['rounds']) || count($state['rounds']) > 1000) {
            throw new InvalidArgumentException('Invalid dealer history.');
        }
        foreach ($state['rounds'] as $index => $round) {
            $dealer->validateRound($round);
            if ($index < count($state['rounds']) - 1 && $round['phase'] !== 'dealt') {
                throw new InvalidArgumentException('Past dealers must have completed their deals.');
            }
            if ($round['shuffle'] !== '') {
                $dealer->choices[$round['seat']] = $round['shuffle'];
            }
        }
        if ($state['choices'] !== $dealer->choices) {
            throw new InvalidArgumentException('Dealer preferences do not match the recorded choices.');
        }
        $dealer->rounds = $state['rounds'];

        return $dealer;
    }

    private function validateRound(mixed $round): void
    {
        if (!is_array($round)) {
            throw new InvalidArgumentException('Invalid dealer round.');
        }
        Validate::keys($round, ['seat', 'cutter', 'minimum', 'maximum', 'phase', 'shuffle', 'cut']);
        if (!is_string($round['seat']) || !array_key_exists($round['seat'], $this->choices)
            || ($round['cutter'] !== null && (!is_string($round['cutter']) || $round['cutter'] === self::HOUSE
                || $round['cutter'] === $round['seat'] || !array_key_exists($round['cutter'], $this->choices)))
            || !is_int($round['minimum']) || !is_int($round['maximum']) || $round['minimum'] < 1
            || $round['maximum'] < $round['minimum'] || !is_string($round['shuffle'])
            || !in_array($round['phase'], ['shuffle', 'cut', 'deal', 'dealt'], true)
        ) {
            throw new InvalidArgumentException('Invalid dealer assignment or cut policy.');
        }
        if ($round['phase'] === 'shuffle') {
            if ($round['shuffle'] !== '') {
                throw new InvalidArgumentException('A pending choice cannot already be selected.');
            }
        } else {
            $this->shufflers->require($round['shuffle']);
        }
        $cutRequired = $round['cutter'] !== null && in_array($round['phase'], ['deal', 'dealt'], true);
        if (($round['phase'] === 'cut' && $round['cutter'] === null)
            || ($cutRequired ? !is_int($round['cut']) || $round['cut'] < $round['minimum'] || $round['cut'] > $round['maximum']
                : $round['cut'] !== null)
        ) {
            throw new InvalidArgumentException('The saved cut does not match the dealing phase.');
        }
    }
}
