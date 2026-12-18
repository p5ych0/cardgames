<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\Preferans;

use P5ych0\CardGames\Games\Common\Cards;
use P5ych0\CardGames\Games\Common\Seats;
use P5ych0\CardGames\Games\Common\State;
use P5ych0\CardGames\Support\Validate;

final class PreferansRecord
{
    public static function current(PreferansGame $game, string $resolution): array
    {
        $state = $game->state;
        $remaining = [];
        foreach (PreferansSeats::slots(Seats::ids($game->setup)) as $id) {
            $remaining[$id] = $game->table->codes(Seats::hand($id));
        }

        return ['dealer_hand' => $state['dealer_hand'], 'dealer_offer' => $state['dealer_offer'], 'shuffle_type' => $state['shuffle_type'], 'dealer' => $state['dealer'], 'cut' => $state['cut'], 'deal_order' => $state['deal_order'], 'first' => $state['first'], 'minimum' => $state['auction_min'], 'bids' => $state['bids'],
            'contract' => $state['contract'], 'declarer' => $state['declarer'], 'kitty' => $state['kitty'],
            'discard' => $game->table->codes('discard'), 'remaining' => $remaining, 'log' => $state['log'], 'tricks' => $state['tricks'],
            'whisters' => (new PreferansPlay($game))->whisters(), 'half_whister' => $state['half_whister'], 'excluded' => $state['excluded'], 'resolution' => $resolution];
    }

    public static function validate(array $record, array $ids, int $minimum, bool $running = false): void
    {
        State::shape($record, ['dealer_hand' => '', 'dealer_offer' => '', 'shuffle_type' => '', 'dealer' => '', 'cut' => 0, 'deal_order' => [], 'first' => '', 'minimum' => 0, 'bids' => [], 'contract' => '', 'declarer' => '', 'kitty' => [],
            'discard' => [], 'remaining' => [], 'log' => [], 'tricks' => [], 'whisters' => [], 'half_whister' => '', 'excluded' => '', 'resolution' => '']);
        State::require(in_array($record['dealer'], $ids, true) && $record['minimum'] === $minimum);
        State::integer($record['cut'], 4, 28);
        State::require($record['first'] === PreferansSeats::hands($ids, $record['dealer'])[0]);
        $bidders = PreferansSeats::bidders($ids, $record['dealer']);
        $auction = Auction::read($record['bids'], $bidders, $bidders[0], $minimum);
        State::require($auction['complete'] && $auction['leader'] === $record['declarer']);
        self::contract($record, $ids, $auction);
        self::resolution($record, $running);
        PreferansDealerWhist::validateRecord($record, $ids);
        self::defence($record, $bidders, $running);
        self::tricks($record, $ids);
    }

    private static function contract(array $record, array $ids, array $auction): void
    {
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
    }

    private static function resolution(array $record, bool $running): void
    {
        $raspasy = $record['contract'] === 'raspasy';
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
    }

    private static function defence(array $record, array $bidders, bool $running): void
    {
        $raspasy = $record['contract'] === 'raspasy';
        $defenders = array_values(array_diff($bidders, [$record['declarer']]));
        State::subset($record['whisters'], [...$defenders, ...($record['dealer_hand'] !== '' ? [$record['dealer']] : [])]);
        State::require($record['half_whister'] === '' || in_array($record['half_whister'], $defenders, true));
        State::require($record['excluded'] === '' || in_array($record['excluded'], $defenders, true));
        if ($raspasy || $record['contract'] === 'misere') {
            State::require($record['whisters'] === [] && $record['half_whister'] === '' && $record['excluded'] === '');
        }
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
    }

    private static function tricks(array $record, array $ids): void
    {
        $raspasy = $record['contract'] === 'raspasy';
        $slots = PreferansSeats::slots($ids);
        Validate::keys($record['remaining'], $slots);
        $hands = PreferansCards::hands($record, $ids);
        $tricks = array_fill_keys($slots, 0);
        foreach ($record['log'] as $index => $trick) {
            $forced = count($ids) !== 2 && $raspasy && $index < 2 ? Cards::suit($record['kitty'][$index]) : '';
            $played = [];
            foreach ($trick['cards'] as $id => $card) {
                if (!(count($ids) === 4 && $raspasy && $id === $record['dealer'])) {
                    State::require(in_array($card, Tricks::legal($hands[$id], $played, $forced, Contracts::trump($record['contract'])), true));
                    $hands[$id] = array_values(array_diff($hands[$id], [$card]));
                }
                $played[$id] = $card;
            }
            State::require($trick['winner'] === Tricks::winner($played, $forced, Contracts::trump($record['contract'])));
            ++$tricks[$trick['winner']];
        }
        State::require($tricks === $record['tricks']);
    }
}
