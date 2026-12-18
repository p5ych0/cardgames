<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\Holdem;

use DomainException;
use P5ych0\CardGames\Components\ChipLedger;
use P5ych0\CardGames\Games\Common\Seats;

/** Card-independent betting state, shared by live play and checkpoint replay. */
final class BettingRound
{
    private ChipLedger $chips;
    private array $round;
    private array $contributions;
    private array $active;
    private array $folded = [];
    private string $street = 'preflop';
    private string $actor;
    private bool $terminal = false;

    public function __construct(private readonly array $before, private readonly string $button, private readonly array $options)
    {
        $ids = array_keys($before);
        $this->active = array_keys(array_filter($before));
        $this->actor = $button;
        $this->chips = new ChipLedger(['pot' => 0, ...array_combine(array_map(Seats::wallet(...), $ids), array_values($before))]);
        $this->round = Betting::initial($ids, $options['big-blind'], true);
        $this->contributions = array_fill_keys($ids, 0);
        $this->postForcedBets();
    }

    private function postForcedBets(): void
    {
        $ids = array_keys($this->before);
        $small = count($this->active) === 2 ? $this->button : Seats::next($ids, $this->button, $this->active);
        $big = Seats::next($ids, $small, $this->active);
        foreach ($this->active as $id) {
            $amount = min($this->options['ante'], $this->chips->balance(Seats::wallet($id)));
            $this->chips->transfer(Seats::wallet($id), 'pot', $amount);
            $this->contributions[$id] += $amount;
        }
        foreach ([$small => 'small-blind', $big => 'big-blind'] as $id => $option) {
            Betting::commit($this->round, $this->contributions, $this->chips, $id, min($this->options[$option], $this->chips->balance(Seats::wallet($id))));
        }
        $this->advance($big);
    }

    public function act(string $actor, string $action, int $total = 0): void
    {
        if ($this->terminal || $actor !== $this->actor) {
            throw new DomainException('Betting action is out of turn.');
        }
        $this->requireAction($actor, $action, $total);
        if ($action === 'fold') {
            $this->folded[] = $actor;
        } else {
            $maximum = $this->round['street'][$actor] + $this->chips->balance(Seats::wallet($actor));
            $raises = $action === 'raise' || ($action === 'all-in' && $maximum > $this->round['to_call']);
            if ($raises) {
                Betting::raise($this->round, $this->contributions, $this->chips, $actor, $action === 'all-in' ? $maximum : $total);
            } else {
                Betting::call($this->round, $this->contributions, $this->chips, $actor);
            }
        }
        $this->advance($actor);
    }

    private function requireAction(string $actor, string $action, int $total): void
    {
        $call = max(0, $this->round['to_call'] - $this->round['street'][$actor]);
        $stack = $this->chips->balance(Seats::wallet($actor));
        $others = array_filter($this->live(), fn (string $id): bool => $id !== $actor && $this->chips->balance(Seats::wallet($id)) > 0);
        $raises = Betting::canRaise($this->round, $actor) && $others !== [] && $stack > $call;
        $valid = match ($action) {
            'fold' => true,
            'check' => $call === 0,
            'call' => $call > 0,
            'raise' => $raises && $total >= Betting::minimum($this->round),
            'all-in' => $raises || $stack <= $call,
            default => false,
        };
        if (!$valid || ($action !== 'raise' && $total !== 0)) {
            throw new DomainException('Illegal betting action.');
        }
    }

    private function advance(string $after): void
    {
        $live = $this->live();
        if (count($live) === 1) {
            $this->terminal = true;

            return;
        }
        while (true) {
            $capable = array_filter($live, fn (string $id): bool => $this->chips->balance(Seats::wallet($id)) > 0);
            if (count($capable) <= 1) {
                $this->round['to_call'] = max(array_intersect_key($this->round['street'], array_flip($live)));
            }
            $pending = Betting::pending($this->round, $this->chips, $live);
            if ($pending !== []) {
                $this->actor = Seats::next(array_keys($this->before), $after, $pending);

                return;
            }
            if ($this->street === 'river') {
                $this->terminal = true;

                return;
            }
            $this->street = ['preflop' => 'flop', 'flop' => 'turn', 'turn' => 'river'][$this->street];
            $this->round = Betting::initial(array_keys($this->before), $this->options['big-blind'], false);
            $after = $this->button;
        }
    }

    private function live(): array
    {
        return array_values(array_diff($this->active, $this->folded));
    }

    public function terminal(): bool
    {
        return $this->terminal;
    }

    public function snapshot(): array
    {
        return ['chips' => $this->chips->snapshot(), 'round' => $this->round, 'contributions' => $this->contributions,
            'active' => $this->active, 'folded' => $this->folded, 'street' => $this->street, 'actor' => $this->actor];
    }
}
