<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\Holdem;

use P5ych0\CardGames\Components\ChipLedger;
use P5ych0\CardGames\Games\Common\Seats;

final readonly class HoldemPlay
{
    public function __construct(private HoldemGame $game)
    {
    }

    public function deal(): void
    {
        $game = $this->game;
        $state = &$game->state;
        $ids = Seats::ids($game->setup);
        $chips = new ChipLedger($state['chips']);
        $state['phase'] = 'betting';
        $small = count($state['active']) === 2 ? $state['button'] : Seats::next($ids, $state['button'], $state['active']);
        $big = Seats::next($ids, $small, $state['active']);
        foreach ($state['active'] as $id) {
            $amount = min($game->setup->options['ante'], $chips->balance(Seats::wallet($id)));
            $chips->transfer(Seats::wallet($id), 'pot', $amount);
            $state['contributions'][$id] += $amount;
        }
        foreach ([$small => 'small-blind', $big => 'big-blind'] as $id => $option) {
            Betting::commit($state['round'], $state['contributions'], $chips, $id, min($game->setup->options[$option], $chips->balance(Seats::wallet($id))));
        }
        $order = array_values(array_intersect(Seats::after($ids, $state['button']), $state['active']));
        for ($round = 0; $round < 2; ++$round) {
            foreach ($order as $id) {
                $game->table->draw(Seats::hand($id));
            }
        }
        $state['chips'] = $chips->snapshot();
        $this->advance($big);
    }

    public function action(string $actor, string $action, array $arguments): void
    {
        $game = $this->game;
        $state = &$game->state;
        $chips = new ChipLedger($state['chips']);
        if ($action === 'fold') {
            $state['folded'][] = $actor;
        } elseif ($action === 'raise' || ($action === 'all-in' && $state['round']['street'][$actor] + $chips->balance(Seats::wallet($actor)) > $state['round']['to_call'])) {
            $total = $action === 'all-in' ? $state['round']['street'][$actor] + $chips->balance(Seats::wallet($actor)) : $arguments['total'];
            Betting::raise($state['round'], $state['contributions'], $chips, $actor, $total);
        } else {
            Betting::call($state['round'], $state['contributions'], $chips, $actor);
        }
        $state['chips'] = $chips->snapshot();
        $this->advance($actor);
    }

    public function live(): array
    {
        $game = $this->game;
        return array_values(array_diff($game->state['active'], $game->state['folded']));
    }

    private function advance(string $after): void
    {
        $game = $this->game;
        $state = &$game->state;
        $ids = Seats::ids($game->setup);
        $chips = new ChipLedger($state['chips']);
        $live = $this->live();
        if (count($live) === 1) {
            $this->settle();

            return;
        }
        while (true) {
            $capable = array_values(array_filter($live, static fn (string $id): bool => $chips->balance(Seats::wallet($id)) > 0));
            if (count($capable) <= 1) {
                $state['round']['to_call'] = max(array_intersect_key($state['round']['street'], array_flip($live)));
            }
            $pending = Betting::pending($state['round'], $chips, $live);
            if ($pending !== []) {
                $state['actor'] = Seats::next($ids, $after, $pending);

                return;
            }
            if ($state['street'] === 'river') {
                $this->settle();

                return;
            }
            $next = ['preflop' => 'flop', 'flop' => 'turn', 'turn' => 'river'][$state['street']];
            $game->table->deck->burn();
            $game->table->draw('board', $next === 'flop' ? 3 : 1);
            $state['street'] = $next;
            $state['round'] = Betting::initial($ids, $game->setup->options['big-blind'], false);
            $after = $state['button'];
        }
    }

    private function settle(): void
    {
        $game = $this->game;
        $state = &$game->state;
        $record = ['before' => $state['before'], 'contributions' => $state['contributions'], 'live' => $this->live(),
            'hands' => [], 'board' => $game->table->codes('board'), 'button' => $state['button']];
        foreach ($record['live'] as $id) {
            $record['hands'][$id] = $game->table->codes(Seats::hand($id));
        }
        $settled = HoldemRules::settlement($record, Seats::ids($game->setup));
        $chips = new ChipLedger($state['chips']);
        foreach ($settled['awards'] as $id => $amount) {
            $chips->transfer('pot', Seats::wallet($id), $amount);
        }
        $state['history'][] = [...$record, ...$settled];
        $state['chips'] = $chips->snapshot();
        $funded = count(array_filter($state['chips'], static fn (int $amount): bool => $amount > 0));
        $state['phase'] = $state['hand'] >= $game->setup->options['hands'] || $funded < 2 ? 'finished' : 'between';
    }
}
