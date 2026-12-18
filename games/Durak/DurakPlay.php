<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\Durak;

use DomainException;
use P5ych0\CardGames\Games\Common\Cards;
use P5ych0\CardGames\Games\Common\Seats;

final readonly class DurakPlay
{
    public function __construct(private DurakGame $game)
    {
    }

    public function deal(): void
    {
        $game = $this->game;
        $ids = Seats::ids($game->setup);
        $last = $game->state['history'] === [] ? '' : $game->state['history'][array_key_last($game->state['history'])];
        $game->state['active'] = $ids;
        $game->state['bout'] = 1;
        $order = Seats::after($ids, $game->dealer->current()['seat']);
        for ($round = 0; $round < 6; ++$round) {
            foreach ($order as $id) {
                $game->table->draw(Seats::hand($id));
            }
        }
        if (!$game->table->deck->isEmpty()) {
            $stock = $game->table->deck->stock();
            $trump = $stock[array_key_last($stock)]->card->code;
            $game->table->deck->cutAt(1);
        } else {
            $hand = $game->table->codes(Seats::hand($order[array_key_last($order)]));
            $trump = $hand[array_key_last($hand)];
        }
        $game->state['trump'] = Cards::suit($trump);
        $game->state['trump_card'] = $trump;
        $attacker = $ids[0];
        $lowest = 15;
        foreach ($ids as $id) {
            foreach ($game->table->codes(Seats::hand($id)) as $card) {
                if (Cards::suit($card) === $game->state['trump'] && Cards::rank($card) < $lowest) {
                    $lowest = Cards::rank($card);
                    $attacker = $id;
                }
            }
        }
        if ($last !== '') {
            $attacker = Seats::next($ids, $last, $ids);
        }
        $this->bout($attacker);
    }

    public function attack(string $actor, array $values, bool $transfer = false): void
    {
        $game = $this->game;
        $cards = array_map(static fn (string $value): int => $game->table->select($value, Seats::hand($actor)), $values);
        $allowed = $transfer ? DurakRules::transferCards($game) : DurakRules::attackCards($game, $actor);
        if (array_diff($cards, $allowed) !== []) {
            throw new DomainException('Every attack must match a rank already on the table.');
        }
        if ($game->table->ids('attack') === [] && count(array_unique(array_map(static fn (int $id): int => Cards::rank($game->table->code($id)), $cards))) !== 1) {
            throw new DomainException('The opening attack must have one rank.');
        }
        if ($transfer) {
            $next = Seats::next(Seats::ids($game->setup), $game->state['defender'], $game->state['active']);
            $limit = min(DurakRules::cap($game), count($game->table->ids(Seats::hand($next))));
        } else {
            $limit = $game->state['limit'];
        }
        if (count($cards) + count($game->table->ids('attack')) > $limit) {
            throw new DomainException('The defender cannot accept this many attacks.');
        }
        foreach ($cards as $id) {
            $game->table->move($id, Seats::hand($actor), 'attack');
        }
        $game->state['passed'] = [];
        if ($transfer) {
            $game->state['attacker'] = $game->state['defender'];
            $game->state['defender'] = $next;
            $game->state['limit'] = $limit;
        }
        if ($game->state['taking']) {
            $this->offer();
        } else {
            $game->state['phase'] = 'defend';
            $game->state['actor'] = $game->state['defender'];
        }
    }

    public function defend(string $attack, string $cover): void
    {
        $game = $this->game;
        $a = $game->table->select($attack, 'attack');
        $c = $game->table->select($cover, Seats::hand($game->state['defender']));
        if (!in_array($a, DurakRules::uncovered($game), true) || !Cards::beats($game->table->code($c), $game->table->code($a), $game->state['trump'])) {
            throw new DomainException('This card cannot cover that attack.');
        }
        $game->table->move($c, Seats::hand($game->state['defender']), 'cover');
        $game->state['covered'][$a] = $c;
        $game->state['passed'] = [];
        $this->offer();
    }

    public function offer(): void
    {
        $game = $this->game;
        if (count($game->table->ids('attack')) < $game->state['limit']) {
            foreach (DurakRules::throwers($game) as $id) {
                if (!in_array($id, $game->state['passed'], true)) {
                    $game->state['phase'] = 'throw';
                    $game->state['actor'] = $id;

                    return;
                }
            }
        }
        if (!$game->state['taking'] && DurakRules::uncovered($game) !== []) {
            $game->state['phase'] = 'defend';
            $game->state['actor'] = $game->state['defender'];

            return;
        }
        $this->finishBout();
    }

    private function finishBout(): void
    {
        $game = $this->game;
        $state = $game->state;
        foreach (['attack', 'cover'] as $zone) {
            if ($state['taking']) {
                $game->table->moveAll($zone, Seats::hand($state['defender']));
            } else {
                $game->table->discard($zone);
            }
        }
        $ids = Seats::ids($game->setup);
        $order = [$state['original'], ...Seats::after($ids, $state['original'])];
        $order = array_values(array_filter(array_unique($order), static fn (string $id): bool => $id !== $state['defender']));
        $order[] = $state['defender'];
        foreach ($order as $id) {
            if (in_array($id, $state['active'], true)) {
                $game->table->draw(Seats::hand($id), min($game->table->deck->count(), max(0, 6 - count($game->table->ids(Seats::hand($id))))));
            }
        }
        $game->state['covered'] = $game->state['passed'] = [];
        if ($game->table->deck->isEmpty()) {
            $game->state['active'] = array_values(array_filter($state['active'], static fn (string $id): bool => $game->table->ids(Seats::hand($id)) !== []));
        }
        if (count($game->state['active']) <= 1) {
            $game->state['history'][] = $game->state['active'][0] ?? '';
            $game->state['phase'] = $game->state['hand'] === $game->setup->options['hands'] ? 'finished' : 'between';

            return;
        }
        ++$game->state['bout'];
        $attacker = !$state['taking'] && in_array($state['defender'], $game->state['active'], true)
            ? $state['defender'] : Seats::next($ids, $state['defender'], $game->state['active']);
        $this->bout($attacker);
    }

    private function bout(string $attacker): void
    {
        $game = $this->game;
        $game->state['attacker'] = $game->state['original'] = $game->state['actor'] = $attacker;
        $game->state['defender'] = Seats::next(Seats::ids($game->setup), $attacker, $game->state['active']);
        $game->state['limit'] = min(DurakRules::cap($game), count($game->table->ids(Seats::hand($game->state['defender']))));
        $game->state['taking'] = false;
        $game->state['covered'] = $game->state['passed'] = [];
        $game->state['phase'] = 'attack';
    }
}
