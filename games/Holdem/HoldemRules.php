<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\Holdem;

use P5ych0\CardGames\Components\ChipLedger;
use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Games\Common\DealFlow;
use P5ych0\CardGames\Games\Common\Seats;
use P5ych0\CardGames\Games\Common\State;
use P5ych0\CardGames\Support\Validate;

final class HoldemRules
{
    public static function initial(GameSetup $setup): array
    {
        $ids = Seats::ids($setup);

        return ['phase' => 'betting', 'hand' => 1, 'button' => $ids[0], 'actor' => $ids[0], 'street' => 'preflop',
            'active' => [], 'folded' => [], 'actions' => [], 'before' => [], 'contributions' => [], 'round' => [], 'history' => [],
            'chips' => ['pot' => 0, ...array_combine(array_map(Seats::wallet(...), $ids), array_values($setup->initialStacks->amounts))]];
    }

    public static function settlement(array $record, array $ids): array
    {
        State::integers($record['before'], $ids, 0, ChipLedger::MAX_SUPPLY);
        State::integers($record['contributions'], $ids, 0, ChipLedger::MAX_SUPPLY);
        State::subset($record['live'], $ids);
        State::require($record['live'] !== [] && in_array($record['button'], $ids, true));
        Validate::keys($record['hands'], $record['live']);
        $cards = $record['board'];
        State::require(array_is_list($cards) && in_array(count($cards), [0, 3, 4, 5], true));
        $strengths = [];
        foreach ($record['hands'] as $id => $hand) {
            State::require(is_array($hand) && array_is_list($hand) && count($hand) === 2);
            $cards = [...$cards, ...$hand];
            if (count($record['live']) > 1) {
                State::require(count($record['board']) === 5);
                $strengths[$id] = PokerHand::best([...$record['board'], ...$hand]);
            } else {
                $strengths[$id] = [0, 0, 0, 0, 0, 0];
            }
        }
        State::require(count(array_unique($cards, SORT_REGULAR)) === count($cards));
        foreach ($cards as $card) {
            State::require(is_string($card) && preg_match('/\A[SHDC][2-9+JQKA]\z/', $card) === 1);
        }
        foreach ($ids as $id) {
            State::require($record['contributions'][$id] <= $record['before'][$id]);
        }
        return Pots::settle($record['contributions'], $strengths, Seats::after($ids, $record['button']));
    }

    public static function validate(HoldemGame $game): void
    {
        $ids = Seats::ids($game->setup);
        State::shape($game->state, self::initial($game->setup));
        $balances = self::history($game, $ids);
        (new HoldemDeal($game))->validate();
        if ((new DealFlow($game))->pending()) {
            (new HoldemDeal($game))->validatePending($balances);

            return;
        }
        self::positions($game, $ids);
        self::bettingRound($game, $ids);
        self::balances($game, $ids, $balances);
        HoldemTrace::validate($game);
    }

    private static function positions(HoldemGame $game, array $ids): void
    {
        $state = $game->state;
        State::require(in_array($state['phase'], ['betting', 'between', 'finished'], true));
        State::integer($state['hand'], 1, $game->setup->options['hands']);
        State::require(in_array($state['button'], $ids, true) && in_array($state['actor'], $ids, true));
        State::subset($state['active'], $ids);
        State::subset($state['folded'], $state['active']);
        State::require(count($state['active']) >= 2 && (new HoldemPlay($game))->live() !== [] && in_array($state['button'], $state['active'], true));
        State::require(in_array($state['street'], ['preflop', 'flop', 'turn', 'river'], true));
        $boardSize = ['preflop' => 0, 'flop' => 3, 'turn' => 4, 'river' => 5][$state['street']];
        State::require(count($game->table->ids('board')) === $boardSize);
        foreach ($ids as $id) {
            State::require(count($game->table->ids(Seats::hand($id))) === (in_array($id, $state['active'], true) ? 2 : 0));
        }
        State::require(count($game->table->discardedIds()) === ['preflop' => 0, 'flop' => 1, 'turn' => 2, 'river' => 3][$state['street']]);
    }

    private static function bettingRound(HoldemGame $game, array $ids): void
    {
        $state = $game->state;
        State::shape($state['round'], Betting::initial($ids, 1, true));
        State::integers($state['round']['street'], $ids, 0, ChipLedger::MAX_SUPPLY);
        State::integers($state['round']['acted_at'], $ids, -1, ChipLedger::MAX_SUPPLY);
        State::integer($state['round']['to_call'], 0, ChipLedger::MAX_SUPPLY);
        State::integer($state['round']['last_raise'], $game->setup->options['big-blind'], ChipLedger::MAX_SUPPLY);
        State::integers($state['contributions'], $ids, 0, ChipLedger::MAX_SUPPLY);
        State::integers($state['before'], $ids, 0, ChipLedger::MAX_SUPPLY);
    }

    private static function history(HoldemGame $game, array $ids): array
    {
        $state = $game->state;
        $balances = $game->setup->initialStacks->amounts;
        State::require(array_is_list($state['history']) && count($state['history']) === $state['hand'] - (int) !in_array($state['phase'], ['between', 'finished'], true));
        foreach ($state['history'] as $record) {
            State::require(is_array($record));
            State::shape($record, ['before' => [], 'contributions' => [], 'live' => [], 'hands' => [], 'board' => [], 'button' => '', 'awards' => [], 'pots' => []]);
            State::require($record['before'] === $balances);
            $computed = self::settlement($record, $ids);
            State::require($record['awards'] === $computed['awards'] && $record['pots'] === $computed['pots']);
            foreach ($ids as $id) {
                $balances[$id] += $record['awards'][$id] - $record['contributions'][$id];
            }
        }

        return $balances;
    }

    private static function balances(HoldemGame $game, array $ids, array $balances): void
    {
        $state = $game->state;
        $chips = new ChipLedger($state['chips']);
        Validate::keys($state['chips'], ['pot', ...array_map(Seats::wallet(...), $ids)]);
        State::require($chips->total() === $game->setup->initialStacks->total);
        if ($state['phase'] === 'betting') {
            State::require($state['before'] === $balances && count((new HoldemPlay($game))->live()) > 1);
            State::require(in_array($state['actor'], Betting::pending($state['round'], $chips, (new HoldemPlay($game))->live()), true));
            State::require($chips->balance('pot') === array_sum($state['contributions']));
        } else {
            $last = $state['history'][array_key_last($state['history'])];
            State::require($last['contributions'] === $state['contributions'] && $last['before'] === $state['before']
                && $last['live'] === (new HoldemPlay($game))->live() && $last['board'] === $game->table->codes('board') && $last['button'] === $state['button']);
            foreach ($last['hands'] as $id => $cards) {
                State::require($cards === $game->table->codes(Seats::hand($id)));
            }
            State::require($chips->balance('pot') === 0);
            State::require(($state['phase'] === 'finished') === ($state['hand'] === $game->setup->options['hands'] || count(array_filter($balances)) < 2));
        }
        foreach ($ids as $id) {
            State::require($state['contributions'][$id] <= $state['before'][$id] && $state['round']['street'][$id] <= $state['contributions'][$id]);
            State::require($chips->balance(Seats::wallet($id)) === $balances[$id] - ($state['phase'] === 'betting' ? $state['contributions'][$id] : 0));
        }
    }
}
