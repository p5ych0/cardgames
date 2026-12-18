<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\Preferans;

use P5ych0\CardGames\Games\Common\Seats;
use P5ych0\CardGames\Games\Common\State;

final class Auction
{
    public static function read(array $bids, array $ids, string $first, int $minimum = 0): array
    {
        State::require(array_is_list($bids));
        $state = ['actor' => $first, 'leader' => '', 'high' => -1, 'passed' => [],
            'called' => array_fill_keys($ids, false), 'misere' => [], 'complete' => false];
        foreach ($bids as $bid) {
            State::require(is_array($bid));
            State::shape($bid, ['actor' => '', 'bid' => '']);
            State::require(!$state['complete'] && $bid['actor'] === $state['actor']);
            $actor = $bid['actor'];
            if ($bid['bid'] === 'pass') {
                $state['passed'][] = $actor;
            } else {
                State::require(array_key_exists($bid['bid'], self::choices($state, $ids, $first, $minimum)));
                $state['high'] = Contracts::index($bid['bid']);
                $state['leader'] = $actor;
                $state['called'][$actor] = true;
                if ($bid['bid'] === 'misere') {
                    $state['misere'][] = $actor;
                }
            }
            $active = array_values(array_diff($ids, $state['passed']));
            $state['complete'] = $active === [] || (count($active) === 1 && $state['leader'] !== '');
            if (!$state['complete']) {
                $state['actor'] = Seats::next($ids, $actor, $active);
            }
        }

        return $state;
    }

    public static function choices(array $auction, array $ids, string $first, int $minimum): array
    {
        if ($auction['complete'] || in_array($auction['actor'], $auction['misere'], true)) {
            return [];
        }
        $order = [$first, ...array_slice(Seats::after($ids, $first), 0, -1)];
        $priority = $auction['leader'] !== '' && array_search($auction['actor'], $order, true) < array_search($auction['leader'], $order, true);
        $choices = [];
        foreach (Contracts::all() as $contract => $label) {
            $index = Contracts::index($contract);
            if (($index > $auction['high'] || ($index === $auction['high'] && $priority)) && $index >= $minimum
                && ($contract !== 'misere' || !$auction['called'][$auction['actor']])
            ) {
                $choices[$contract] = $label;
            }
        }

        return $choices;
    }
}
