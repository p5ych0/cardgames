<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\Preferans;

use P5ych0\CardGames\Games\Common\Cards;
use P5ych0\CardGames\Games\Common\Seats;
use P5ych0\CardGames\Games\Common\State;
use P5ych0\CardGames\Support\Validate;

final class PreferansRecord
{
    public static function current(PreferansGame $g, string $resolution): array
    {
        $s = $g->state;
        $remaining = [];
        foreach (Seats::ids($g->setup) as $id) {
            $remaining[$id] = $g->table->codes(Seats::hand($id));
        }

        return ['first' => $s['first'], 'minimum' => $s['auction_min'], 'bids' => $s['bids'],
            'contract' => $s['contract'], 'declarer' => $s['declarer'], 'kitty' => $s['kitty'],
            'discard' => $g->table->codes('discard'), 'remaining' => $remaining, 'log' => $s['log'], 'tricks' => $s['tricks'],
            'whisters' => PreferansPlay::whisters($g), 'half_whister' => $s['half_whister'], 'excluded' => $s['excluded'], 'resolution' => $resolution];
    }

    public static function validate(array $record, array $ids, int $minimum, bool $running = false): void
    {
        State::shape($record, ['first' => '', 'minimum' => 0, 'bids' => [], 'contract' => '', 'declarer' => '', 'kitty' => [],
            'discard' => [], 'remaining' => [], 'log' => [], 'tricks' => [], 'whisters' => [], 'half_whister' => '', 'excluded' => '', 'resolution' => '']);
        State::require(in_array($record['first'], $ids, true) && $record['minimum'] === $minimum);
        $auction = Auction::read($record['bids'], $ids, $record['first'], $minimum);
        State::require($auction['complete'] && $auction['leader'] === $record['declarer']);
        $raspasy = $record['contract'] === 'raspasy';
        if ($raspasy) {
            State::require($record['declarer'] === '' && $record['whisters'] === [] && $record['discard'] === []);
        } else {
            State::require(in_array($record['declarer'], $ids, true));
            $bid = array_keys(Contracts::all())[$auction['high']];
            State::require($bid === 'misere' ? $record['contract'] === 'misere'
                : $record['contract'] !== 'misere' && Contracts::index($record['contract']) >= $auction['high']);
            State::require(array_is_list($record['discard']) && count($record['discard']) === 2);
        }
        State::require(array_is_list($record['kitty']) && count($record['kitty']) === 2);
        State::require(count(array_unique($record['kitty'], SORT_REGULAR)) === 2);
        State::require(in_array($record['resolution'], $running ? ['running'] : ['played', 'unopposed', 'half'], true));
        State::require(array_is_list($record['log']) && count($record['log']) <= 10);
        if (!$running) {
            State::require(count($record['log']) === ($record['resolution'] === 'played' ? 10 : 0));
            if ($record['resolution'] !== 'played') {
                State::require(!$raspasy && $record['contract'] !== 'misere' && $record['whisters'] === []);
            }
        }
        $defenders = array_values(array_diff($ids, [$record['declarer']]));
        State::subset($record['whisters'], $defenders);
        State::require($record['half_whister'] === '' || in_array($record['half_whister'], $defenders, true));
        State::require($record['excluded'] === '' || in_array($record['excluded'], $defenders, true));
        if ($record['resolution'] === 'half') {
            State::require(Contracts::quota($record['contract']) >= 2 && $record['half_whister'] !== '' && $record['excluded'] === '');
        }
        if ($record['excluded'] !== '') {
            State::require($record['excluded'] === $record['half_whister'] && count($record['whisters']) === 1
                && !in_array($record['excluded'], $record['whisters'], true));
        }
        if (!$running && $record['resolution'] === 'played' && !$raspasy && $record['contract'] !== 'misere') {
            State::require($record['whisters'] !== []);
        }
        Validate::keys($record['remaining'], $ids);
        $hands = $record['remaining'];
        foreach ($hands as $hand) {
            State::require(is_array($hand) && array_is_list($hand));
        }
        foreach ($record['log'] as $trick) {
            State::require(is_array($trick));
            State::shape($trick, ['cards' => [], 'winner' => '']);
            Validate::keys($trick['cards'], $ids);
            State::require(in_array($trick['winner'], $ids, true));
            foreach ($trick['cards'] as $id => $card) {
                $hands[$id][] = $card;
            }
        }
        $cards = [...($raspasy ? $record['kitty'] : $record['discard']), ...array_merge(...array_values($hands))];
        $expected = array_column(Cards::pack(32), 'code');
        sort($cards);
        sort($expected);
        State::require($cards === $expected);
        foreach ($hands as $hand) {
            State::require(count($hand) === 10);
        }
        if (!$raspasy) {
            State::require(array_diff($record['kitty'], [...$hands[$record['declarer']], ...$record['discard']]) === []);
        }
        $tricks = array_fill_keys($ids, 0);
        $leader = $record['first'];
        foreach ($record['log'] as $index => $trick) {
            $order = [$leader, ...array_slice(Seats::after($ids, $leader), 0, -1)];
            State::require(array_keys($trick['cards']) === $order);
            $forced = $raspasy && $index < 2 ? Cards::suit($record['kitty'][$index]) : '';
            $played = [];
            foreach ($trick['cards'] as $id => $card) {
                State::require(in_array($card, Tricks::legal($hands[$id], $played, $forced, Contracts::trump($record['contract'])), true));
                $hands[$id] = array_values(array_diff($hands[$id], [$card]));
                $played[$id] = $card;
            }
            State::require($trick['winner'] === Tricks::winner($played, $forced, Contracts::trump($record['contract'])));
            ++$tricks[$trick['winner']];
            $leader = $raspasy && $index < 2 ? $record['first'] : $trick['winner'];
        }
        State::require($tricks === $record['tricks']);
    }
}
