<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\Durak;

use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Games\Common\Cards;
use P5ych0\CardGames\Games\Common\Seats;
use P5ych0\CardGames\Games\Common\State;

final class DurakRules
{
    public static function initial(GameSetup $setup, bool $transfer): array
    {
        $ids = Seats::ids($setup);

        return ['phase' => 'attack', 'transfer' => $transfer, 'hand' => 1, 'bout' => 1, 'trump' => '', 'trump_card' => '',
            'attacker' => $ids[0], 'original' => $ids[0], 'defender' => $ids[1], 'actor' => $ids[0],
            'active' => $ids, 'limit' => 6, 'taking' => false, 'covered' => [], 'passed' => [], 'history' => []];
    }

    public static function cap(DurakGame $game): int
    {
        return min($game->setup->options['attack-limit'], $game->state['bout'] === 1 ? $game->setup->options['first-bout-limit'] : 6);
    }

    public static function throwers(DurakGame $game): array
    {
        $s = $game->state;
        $order = [$s['attacker'], ...Seats::after(Seats::ids($game->setup), $s['attacker'])];
        $order = array_values(array_unique($order));
        $neighbours = [Seats::next(Seats::ids($game->setup), $s['defender'], $s['active'])];
        $before = Seats::after($s['active'], $s['defender']);
        $neighbours[] = $before[count($before) - 2];

        return array_values(array_filter($order, static fn (string $id): bool => $id !== $s['defender']
            && in_array($id, $s['active'], true) && $game->table->ids(Seats::hand($id)) !== []
            && ($game->setup->options['throwers'] === 'all' || in_array($id, $neighbours, true))));
    }

    public static function attackCards(DurakGame $game, string $actor): array
    {
        $table = [...$game->table->codes('attack'), ...$game->table->codes('cover')];
        $ranks = array_map(Cards::rank(...), $table);

        return array_values(array_filter($game->table->ids(Seats::hand($actor)),
            static fn (int $id): bool => $ranks === [] || in_array(Cards::rank($game->table->code($id)), $ranks, true)));
    }

    public static function uncovered(DurakGame $game): array
    {
        return array_values(array_diff($game->table->ids('attack'), array_keys($game->state['covered'])));
    }

    public static function transferCards(DurakGame $game): array
    {
        $s = $game->state;
        if (!$s['transfer'] || $s['covered'] !== [] || ($s['bout'] === 1 && !$game->setup->options['transfer-first'])) {
            return [];
        }
        $next = Seats::next(Seats::ids($game->setup), $s['defender'], $s['active']);
        $capacity = min(self::cap($game), count($game->table->ids(Seats::hand($next))));
        if (count($game->table->ids('attack')) >= $capacity) {
            return [];
        }

        return self::attackCards($game, $s['defender']);
    }

    public static function validate(DurakGame $game, bool $transfer): void
    {
        $s = $game->state;
        $ids = Seats::ids($game->setup);
        State::shape($s, self::initial($game->setup, $transfer));
        State::require($s['transfer'] === $transfer && in_array($s['phase'], ['attack', 'defend', 'throw', 'between', 'finished'], true));
        State::integer($s['hand'], 1, $game->setup->options['hands']);
        State::integer($s['bout'], 1, 100000);
        State::integer($s['limit'], 1, self::cap($game));
        State::require(in_array($s['trump'], ['S', 'H', 'D', 'C'], true));
        State::require(Cards::suit($s['trump_card']) === $s['trump'] && in_array($s['trump_card'], array_column($game->table->snapshot()['deck']['cards'], 'code'), true));
        State::subset($s['active'], $ids);
        State::subset($s['passed'], $ids);
        foreach (['attacker', 'original', 'defender', 'actor'] as $key) {
            State::require(in_array($s[$key], $ids, true));
        }
        State::require($s['attacker'] !== $s['defender'] && array_is_list($s['history']));
        foreach ($s['history'] as $loser) {
            State::require($loser === '' || in_array($loser, $ids, true));
        }
        $boundary = in_array($s['phase'], ['between', 'finished'], true);
        State::require(count($s['history']) === $s['hand'] - ($boundary ? 0 : 1));
        State::require(($s['phase'] === 'finished') === ($boundary && $s['hand'] === $game->setup->options['hands']));
        $attack = $game->table->ids('attack');
        $cover = $game->table->ids('cover');
        State::require(count($attack) <= $s['limit'] && count($cover) === count($s['covered']));
        $assigned = [];
        foreach ($s['covered'] as $a => $c) {
            State::require(is_int($a) && is_int($c) && in_array($a, $attack, true) && in_array($c, $cover, true)
                && !in_array($c, $assigned, true) && Cards::beats($game->table->code($c), $game->table->code($a), $s['trump']));
            $assigned[] = $c;
        }
        if ($boundary) {
            State::require($attack === [] && $cover === [] && count($s['active']) <= 1 && $game->table->deck->isEmpty());
            $holding = array_values(array_filter($ids, static fn (string $id): bool => $game->table->ids(Seats::hand($id)) !== []));
            State::require($s['active'] === $holding && $s['history'][array_key_last($s['history'])] === ($holding[0] ?? ''));
        } else {
            State::require(count($s['active']) >= 2 && in_array($s['attacker'], $s['active'], true) && in_array($s['defender'], $s['active'], true));
            if ($s['phase'] === 'attack') {
                State::require($attack === [] && !$s['taking'] && $s['actor'] === $s['attacker']);
            } elseif ($s['phase'] === 'defend') {
                State::require(self::uncovered($game) !== [] && !$s['taking'] && $s['actor'] === $s['defender']);
            } else {
                State::require($attack !== [] && in_array($s['actor'], self::throwers($game), true)
                    && !in_array($s['actor'], $s['passed'], true));
            }
        }
        foreach ($ids as $id) {
            State::require(in_array($id, $s['active'], true) || $game->table->ids(Seats::hand($id)) === []);
        }
    }
}
