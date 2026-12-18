<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\Preferans;

use P5ych0\CardGames\Games\Common\Cards;
use P5ych0\CardGames\Games\Common\Seats;
use P5ych0\CardGames\Games\Common\State;

final class PreferansCards
{
    public static function dealt(array $ids, string $dealer, array $order): array
    {
        State::require(array_is_list($order));
        $sorted = $order;
        $expected = array_column(Cards::pack(32), 'code');
        sort($sorted);
        sort($expected);
        State::require($sorted === $expected);
        $zones = array_fill_keys([...array_map(Seats::hand(...), PreferansSeats::slots($ids)), 'kitty'], []);
        foreach (PreferansDeal::packets(PreferansSeats::hands($ids, $dealer)) as $index => $zone) {
            $zones[$zone] = [...$zones[$zone], ...array_slice($order, 2 * $index, 2)];
        }

        return $zones;
    }

    public static function same(array $actual, array $expected): void
    {
        sort($actual);
        sort($expected);
        State::require($actual === $expected);
    }

    public static function beforePlay(PreferansGame $game, array $ids): void
    {
        $state = $game->state;
        $dealt = self::dealt($ids, $state['dealer'], $state['deal_order']);
        foreach (PreferansSeats::slots($ids) as $id) {
            $expected = $dealt[Seats::hand($id)];
            if ($id === $state['declarer']) {
                $expected = [...$expected, ...$dealt['kitty']];
            }
            self::same($game->table->codes(Seats::hand($id)), $expected);
        }
        State::require($game->table->codes('kitty') === ($state['phase'] === 'auction' ? $dealt['kitty'] : []));
        State::require($state['kitty'] === ($state['phase'] === 'auction' ? [] : $dealt['kitty']));
    }

    public static function hands(array $record, array $ids): array
    {
        $hands = $record['remaining'];
        foreach ($hands as $hand) {
            State::require(is_array($hand) && array_is_list($hand));
        }
        $log = [];
        foreach ($record['log'] as $index => $trick) {
            State::require(is_array($trick));
            State::shape($trick, ['cards' => [], 'winner' => '']);
            $order = PreferansSeats::order($ids, $record['dealer'], $record['contract'], $log);
            State::require(array_keys($trick['cards']) === $order && in_array($trick['winner'], $order, true));
            foreach ($trick['cards'] as $id => $card) {
                if (count($order) === 4 && $id === $record['dealer']) {
                    State::require($card === $record['kitty'][$index]);
                } else {
                    $hands[$id][] = $card;
                }
            }
            $log[] = $trick;
        }
        $dealt = self::dealt($ids, $record['dealer'], $record['deal_order']);
        State::require($record['kitty'] === $dealt['kitty']);
        foreach ($hands as $id => $hand) {
            $expected = $dealt[Seats::hand($id)];
            if ($id === $record['declarer']) {
                $expected = [...$expected, ...$dealt['kitty']];
                $hand = [...$hand, ...$record['discard']];
            }
            self::same($hand, $expected);
        }

        return $hands;
    }
}
