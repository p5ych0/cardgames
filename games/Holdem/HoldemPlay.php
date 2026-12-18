<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\Holdem;

use P5ych0\CardGames\Components\ChipLedger;
use P5ych0\CardGames\Games\Common\Seats;

final class HoldemPlay
{
    public static function deal(HoldemGame $g, bool $next): void
    {
        $s = &$g->state;
        $ids = Seats::ids($g->setup);
        $chips = new ChipLedger($s['chips']);
        $s['active'] = array_values(array_filter($ids, static fn (string $id): bool => $chips->balance(Seats::wallet($id)) > 0));
        if ($next) {
            ++$s['hand'];
            $s['button'] = Seats::next($ids, $s['button'], $s['active']);
            $g->table->reset($g->services->random);
        }
        $s['before'] = array_combine($ids, array_map(static fn (string $id): int => $chips->balance(Seats::wallet($id)), $ids));
        $s['folded'] = [];
        $s['contributions'] = array_fill_keys($ids, 0);
        $s['round'] = Betting::initial($ids, $g->setup->options['big-blind'], true);
        $s['street'] = 'preflop';
        $s['phase'] = 'betting';
        $small = count($s['active']) === 2 ? $s['button'] : Seats::next($ids, $s['button'], $s['active']);
        $big = Seats::next($ids, $small, $s['active']);
        foreach ($s['active'] as $id) {
            $amount = min($g->setup->options['ante'], $chips->balance(Seats::wallet($id)));
            $chips->transfer(Seats::wallet($id), 'pot', $amount);
            $s['contributions'][$id] += $amount;
        }
        foreach ([$small => 'small-blind', $big => 'big-blind'] as $id => $option) {
            Betting::commit($s['round'], $s['contributions'], $chips, $id, min($g->setup->options[$option], $chips->balance(Seats::wallet($id))));
        }
        $order = array_values(array_intersect(Seats::after($ids, $s['button']), $s['active']));
        for ($round = 0; $round < 2; ++$round) {
            foreach ($order as $id) {
                $g->table->draw(Seats::hand($id));
            }
        }
        $s['chips'] = $chips->snapshot();
        self::advance($g, $big);
    }

    public static function action(HoldemGame $g, string $actor, string $action, array $arguments): void
    {
        $s = &$g->state;
        $chips = new ChipLedger($s['chips']);
        if ($action === 'fold') {
            $s['folded'][] = $actor;
        } elseif ($action === 'raise' || ($action === 'all-in' && $s['round']['street'][$actor] + $chips->balance(Seats::wallet($actor)) > $s['round']['to_call'])) {
            $total = $action === 'all-in' ? $s['round']['street'][$actor] + $chips->balance(Seats::wallet($actor)) : $arguments['total'];
            Betting::raise($s['round'], $s['contributions'], $chips, $actor, $total);
        } else {
            Betting::call($s['round'], $s['contributions'], $chips, $actor);
        }
        $s['chips'] = $chips->snapshot();
        self::advance($g, $actor);
    }

    public static function live(HoldemGame $g): array
    {
        return array_values(array_diff($g->state['active'], $g->state['folded']));
    }

    private static function advance(HoldemGame $g, string $after): void
    {
        $s = &$g->state;
        $ids = Seats::ids($g->setup);
        $chips = new ChipLedger($s['chips']);
        $live = self::live($g);
        if (count($live) === 1) {
            self::settle($g);

            return;
        }
        while (true) {
            $capable = array_values(array_filter($live, static fn (string $id): bool => $chips->balance(Seats::wallet($id)) > 0));
            if (count($capable) <= 1) {
                $s['round']['to_call'] = max(array_intersect_key($s['round']['street'], array_flip($live)));
            }
            $pending = Betting::pending($s['round'], $chips, $live);
            if ($pending !== []) {
                $s['actor'] = Seats::next($ids, $after, $pending);

                return;
            }
            if ($s['street'] === 'river') {
                self::settle($g);

                return;
            }
            $next = ['preflop' => 'flop', 'flop' => 'turn', 'turn' => 'river'][$s['street']];
            $g->table->deck->burn();
            $g->table->draw('board', $next === 'flop' ? 3 : 1);
            $s['street'] = $next;
            $s['round'] = Betting::initial($ids, $g->setup->options['big-blind'], false);
            $after = $s['button'];
        }
    }

    private static function settle(HoldemGame $g): void
    {
        $s = &$g->state;
        $record = ['before' => $s['before'], 'contributions' => $s['contributions'], 'live' => self::live($g),
            'hands' => [], 'board' => $g->table->codes('board'), 'button' => $s['button']];
        foreach ($record['live'] as $id) {
            $record['hands'][$id] = $g->table->codes(Seats::hand($id));
        }
        $settled = HoldemRules::settlement($record, Seats::ids($g->setup));
        $chips = new ChipLedger($s['chips']);
        foreach ($settled['awards'] as $id => $amount) {
            $chips->transfer('pot', Seats::wallet($id), $amount);
        }
        $s['history'][] = [...$record, ...$settled];
        $s['chips'] = $chips->snapshot();
        $funded = count(array_filter($s['chips'], static fn (int $amount): bool => $amount > 0));
        $s['phase'] = $s['hand'] >= $g->setup->options['hands'] || $funded < 2 ? 'finished' : 'between';
    }
}
