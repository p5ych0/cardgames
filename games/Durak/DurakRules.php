<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\Durak;

use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Games\Common\Cards;
use P5ych0\CardGames\Games\Common\DealFlow;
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
        $state = $game->state;
        $order = [$state['attacker'], ...Seats::after(Seats::ids($game->setup), $state['attacker'])];
        $order = array_values(array_unique($order));
        $neighbours = [Seats::next(Seats::ids($game->setup), $state['defender'], $state['active'])];
        $before = Seats::after($state['active'], $state['defender']);
        $neighbours[] = $before[count($before) - 2];

        return array_values(array_filter($order, static fn (string $id): bool => $id !== $state['defender']
            && in_array($id, $state['active'], true) && $game->table->ids(Seats::hand($id)) !== []
            && ($game->setup->options['throwers'] === 'all' || in_array($id, $neighbours, true))));
    }

    public static function attackCards(DurakGame $game, string $actor): array
    {
        $table = [...$game->table->codes('attack'), ...$game->table->codes('cover')];
        $ranks = array_map(Cards::rank(...), $table);

        return array_values(array_filter(
            $game->table->ids(Seats::hand($actor)),
            static fn (int $id): bool => $ranks === [] || in_array(Cards::rank($game->table->code($id)), $ranks, true)
        ));
    }

    public static function uncovered(DurakGame $game): array
    {
        return array_values(array_diff($game->table->ids('attack'), array_keys($game->state['covered'])));
    }

    public static function transferCards(DurakGame $game): array
    {
        $state = $game->state;
        if (!$state['transfer'] || $state['covered'] !== [] || ($state['bout'] === 1 && !$game->setup->options['transfer-first'])) {
            return [];
        }
        $next = Seats::next(Seats::ids($game->setup), $state['defender'], $state['active']);
        $capacity = min(self::cap($game), count($game->table->ids(Seats::hand($next))));
        if (count($game->table->ids('attack')) >= $capacity) {
            return [];
        }

        return self::attackCards($game, $state['defender']);
    }

    public static function validate(DurakGame $game, bool $transfer): void
    {
        $state = $game->state;
        $ids = Seats::ids($game->setup);
        State::shape($state, self::initial($game->setup, $transfer));
        State::require($state['transfer'] === $transfer);
        (new DurakDeal($game))->validate();
        if ((new DealFlow($game))->pending()) {
            return;
        }
        State::require($state['transfer'] === $transfer && in_array($state['phase'], ['attack', 'defend', 'throw', 'between', 'finished'], true));
        State::integer($state['hand'], 1, $game->setup->options['hands']);
        State::integer($state['bout'], 1, 100000);
        State::integer($state['limit'], 1, self::cap($game));
        self::trump($game);
        State::subset($state['active'], $ids);
        State::subset($state['passed'], $ids);
        foreach (['attacker', 'original', 'defender', 'actor'] as $key) {
            State::require(in_array($state[$key], $ids, true));
        }
        State::require($state['attacker'] !== $state['defender'] && array_is_list($state['history']));
        foreach ($state['history'] as $loser) {
            State::require($loser === '' || in_array($loser, $ids, true));
        }
        $boundary = in_array($state['phase'], ['between', 'finished'], true);
        State::require(count($state['history']) === $state['hand'] - ($boundary ? 0 : 1));
        State::require(($state['phase'] === 'finished') === ($boundary && $state['hand'] === $game->setup->options['hands']));
        [$attack, $cover] = self::covers($game);
        self::phase($game, $ids, $boundary, $attack, $cover);
        foreach ($ids as $id) {
            State::require(in_array($id, $state['active'], true) || $game->table->ids(Seats::hand($id)) === []);
        }
    }

    private static function trump(DurakGame $game): void
    {
        $state = $game->state;
        State::require(in_array($state['trump'], ['S', 'H', 'D', 'C'], true));
        State::require(Cards::suit($state['trump_card']) === $state['trump'] && in_array($state['trump_card'], array_column($game->table->snapshot()['deck']['cards'], 'code'), true));
        $deck = $game->table->snapshot()['deck'];
        if ($deck['stock'] !== []) {
            State::require($state['trump_card'] === $deck['cards'][$deck['stock'][0]]['code']);
        }
    }

    private static function covers(DurakGame $game): array
    {
        $state = $game->state;
        $attack = $game->table->ids('attack');
        $cover = $game->table->ids('cover');
        State::require(count($attack) <= $state['limit'] && count($cover) === count($state['covered']));
        $assigned = [];
        foreach ($state['covered'] as $a => $c) {
            State::require(is_int($a) && is_int($c) && in_array($a, $attack, true) && in_array($c, $cover, true)
                && !in_array($c, $assigned, true) && Cards::beats($game->table->code($c), $game->table->code($a), $state['trump']));
            $assigned[] = $c;
        }

        return [$attack, $cover];
    }

    private static function phase(DurakGame $game, array $ids, bool $boundary, array $attack, array $cover): void
    {
        $state = $game->state;
        if ($boundary) {
            State::require($attack === [] && $cover === [] && count($state['active']) <= 1 && $game->table->isEmpty());
            $holding = array_values(array_filter($ids, static fn (string $id): bool => $game->table->ids(Seats::hand($id)) !== []));
            State::require($state['active'] === $holding && $state['history'][array_key_last($state['history'])] === ($holding[0] ?? ''));
        } else {
            State::require(count($state['active']) >= 2 && in_array($state['attacker'], $state['active'], true) && in_array($state['defender'], $state['active'], true));
            if ($state['phase'] === 'attack') {
                State::require($attack === [] && !$state['taking'] && $state['actor'] === $state['attacker']);
            } elseif ($state['phase'] === 'defend') {
                State::require(self::uncovered($game) !== [] && !$state['taking'] && $state['actor'] === $state['defender']);
            } else {
                State::require($attack !== [] && in_array($state['actor'], self::throwers($game), true)
                    && !in_array($state['actor'], $state['passed'], true));
            }
        }
    }
}
