<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\Durak;

use DomainException;
use P5ych0\CardGames\Games\Common\Cards;
use P5ych0\CardGames\Games\Common\Seats;

final class DurakPlay
{
    public static function deal(DurakGame $g, bool $reshuffle): void
    {
        $ids = Seats::ids($g->setup);
        $last = $g->state['history'] === [] ? '' : $g->state['history'][array_key_last($g->state['history'])];
        if ($reshuffle) {
            $g->table->reset($g->services->random);
        }
        $g->state['active'] = $ids;
        $g->state['bout'] = 1;
        for ($round = 0; $round < 6; ++$round) {
            foreach ($ids as $id) {
                $g->table->draw(Seats::hand($id));
            }
        }
        if (!$g->table->deck->isEmpty()) {
            $stock = $g->table->deck->stock();
            $trump = $stock[array_key_last($stock)]->card->code;
            $g->table->deck->cutAt(1);
        } else {
            $hand = $g->table->codes(Seats::hand($ids[array_key_last($ids)]));
            $trump = $hand[array_key_last($hand)];
        }
        $g->state['trump'] = Cards::suit($trump);
        $g->state['trump_card'] = $trump;
        $attacker = $ids[0];
        $lowest = 15;
        foreach ($ids as $id) {
            foreach ($g->table->codes(Seats::hand($id)) as $card) {
                if (Cards::suit($card) === $g->state['trump'] && Cards::rank($card) < $lowest) {
                    $lowest = Cards::rank($card);
                    $attacker = $id;
                }
            }
        }
        if ($last !== '') {
            $attacker = Seats::next($ids, $last, $ids);
        }
        self::bout($g, $attacker);
    }

    public static function attack(DurakGame $g, string $actor, array $values, bool $transfer = false): void
    {
        $cards = array_map(static fn (string $value): int => $g->table->select($value, Seats::hand($actor)), $values);
        $allowed = $transfer ? DurakRules::transferCards($g) : DurakRules::attackCards($g, $actor);
        if (array_diff($cards, $allowed) !== []) {
            throw new DomainException('Every attack must match a rank already on the table.');
        }
        if ($g->table->ids('attack') === [] && count(array_unique(array_map(static fn (int $id): int => Cards::rank($g->table->code($id)), $cards))) !== 1) {
            throw new DomainException('The opening attack must have one rank.');
        }
        if ($transfer) {
            $next = Seats::next(Seats::ids($g->setup), $g->state['defender'], $g->state['active']);
            $limit = min(DurakRules::cap($g), count($g->table->ids(Seats::hand($next))));
        } else {
            $limit = $g->state['limit'];
        }
        if (count($cards) + count($g->table->ids('attack')) > $limit) {
            throw new DomainException('The defender cannot accept this many attacks.');
        }
        foreach ($cards as $id) {
            $g->table->move($id, Seats::hand($actor), 'attack');
        }
        $g->state['passed'] = [];
        if ($transfer) {
            $g->state['attacker'] = $g->state['defender'];
            $g->state['defender'] = $next;
            $g->state['limit'] = $limit;
        }
        if ($g->state['taking']) {
            self::offer($g);
        } else {
            $g->state['phase'] = 'defend';
            $g->state['actor'] = $g->state['defender'];
        }
    }

    public static function defend(DurakGame $g, string $attack, string $cover): void
    {
        $a = $g->table->select($attack, 'attack');
        $c = $g->table->select($cover, Seats::hand($g->state['defender']));
        if (!in_array($a, DurakRules::uncovered($g), true) || !Cards::beats($g->table->code($c), $g->table->code($a), $g->state['trump'])) {
            throw new DomainException('This card cannot cover that attack.');
        }
        $g->table->move($c, Seats::hand($g->state['defender']), 'cover');
        $g->state['covered'][$a] = $c;
        $g->state['passed'] = [];
        self::offer($g);
    }

    public static function offer(DurakGame $g): void
    {
        if (count($g->table->ids('attack')) < $g->state['limit']) {
            foreach (DurakRules::throwers($g) as $id) {
                if (!in_array($id, $g->state['passed'], true)) {
                    $g->state['phase'] = 'throw';
                    $g->state['actor'] = $id;

                    return;
                }
            }
        }
        if (!$g->state['taking'] && DurakRules::uncovered($g) !== []) {
            $g->state['phase'] = 'defend';
            $g->state['actor'] = $g->state['defender'];

            return;
        }
        self::finishBout($g);
    }

    private static function finishBout(DurakGame $g): void
    {
        $s = $g->state;
        foreach (['attack', 'cover'] as $zone) {
            if ($s['taking']) {
                $g->table->moveAll($zone, Seats::hand($s['defender']));
            } else {
                $g->table->discard($zone);
            }
        }
        $ids = Seats::ids($g->setup);
        $order = [$s['original'], ...Seats::after($ids, $s['original'])];
        $order = array_values(array_filter(array_unique($order), static fn (string $id): bool => $id !== $s['defender']));
        $order[] = $s['defender'];
        foreach ($order as $id) {
            if (in_array($id, $s['active'], true)) {
                $g->table->draw(Seats::hand($id), min($g->table->deck->count(), max(0, 6 - count($g->table->ids(Seats::hand($id))))));
            }
        }
        $g->state['covered'] = $g->state['passed'] = [];
        if ($g->table->deck->isEmpty()) {
            $g->state['active'] = array_values(array_filter($s['active'], static fn (string $id): bool => $g->table->ids(Seats::hand($id)) !== []));
        }
        if (count($g->state['active']) <= 1) {
            $g->state['history'][] = $g->state['active'][0] ?? '';
            $g->state['phase'] = $g->state['hand'] === $g->setup->options['hands'] ? 'finished' : 'between';

            return;
        }
        ++$g->state['bout'];
        $attacker = !$s['taking'] && in_array($s['defender'], $g->state['active'], true)
            ? $s['defender'] : Seats::next($ids, $s['defender'], $g->state['active']);
        self::bout($g, $attacker);
    }

    private static function bout(DurakGame $g, string $attacker): void
    {
        $g->state['attacker'] = $g->state['original'] = $g->state['actor'] = $attacker;
        $g->state['defender'] = Seats::next(Seats::ids($g->setup), $attacker, $g->state['active']);
        $g->state['limit'] = min(DurakRules::cap($g), count($g->table->ids(Seats::hand($g->state['defender']))));
        $g->state['taking'] = false;
        $g->state['covered'] = $g->state['passed'] = [];
        $g->state['phase'] = 'attack';
    }
}
