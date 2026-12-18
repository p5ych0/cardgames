<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\Holdem;

use P5ych0\CardGames\Components\ChipLedger;
use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Games\Common\Seats;
use P5ych0\CardGames\Games\Common\State;
use P5ych0\CardGames\Support\Validate;

final class HoldemRules
{
    public static function initial(GameSetup $setup): array
    {
        $ids = Seats::ids($setup);

        return ['phase' => 'betting', 'hand' => 1, 'button' => $ids[0], 'actor' => $ids[0], 'street' => 'preflop',
            'active' => [], 'folded' => [], 'before' => [], 'contributions' => [], 'round' => [], 'history' => [],
            'chips' => ['pot' => 0, ...array_fill_keys(array_map(Seats::wallet(...), $ids), $setup->options['stack'])]];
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

    public static function validate(HoldemGame $g): void
    {
        $s = $g->state;
        $ids = Seats::ids($g->setup);
        State::shape($s, self::initial($g->setup));
        State::require(in_array($s['phase'], ['betting', 'between', 'finished'], true));
        State::integer($s['hand'], 1, $g->setup->options['hands']);
        State::require(in_array($s['button'], $ids, true) && in_array($s['actor'], $ids, true));
        State::subset($s['active'], $ids);
        State::subset($s['folded'], $s['active']);
        State::require(count($s['active']) >= 2 && HoldemPlay::live($g) !== [] && in_array($s['button'], $s['active'], true));
        State::require(in_array($s['street'], ['preflop', 'flop', 'turn', 'river'], true));
        $boardSize = ['preflop' => 0, 'flop' => 3, 'turn' => 4, 'river' => 5][$s['street']];
        State::require(count($g->table->ids('board')) === $boardSize);
        foreach ($ids as $id) {
            State::require(count($g->table->ids(Seats::hand($id))) === (in_array($id, $s['active'], true) ? 2 : 0));
        }
        State::require(count($g->table->deck->discarded()) === ['preflop' => 0, 'flop' => 1, 'turn' => 2, 'river' => 3][$s['street']]);
        State::shape($s['round'], Betting::initial($ids, 1, true));
        State::integers($s['round']['street'], $ids, 0, ChipLedger::MAX_SUPPLY);
        State::integers($s['round']['acted_at'], $ids, -1, ChipLedger::MAX_SUPPLY);
        State::integer($s['round']['to_call'], 0, ChipLedger::MAX_SUPPLY);
        State::integer($s['round']['last_raise'], $g->setup->options['big-blind'], ChipLedger::MAX_SUPPLY);
        State::integers($s['contributions'], $ids, 0, ChipLedger::MAX_SUPPLY);
        State::integers($s['before'], $ids, 0, ChipLedger::MAX_SUPPLY);
        $balances = array_fill_keys($ids, $g->setup->options['stack']);
        State::require(array_is_list($s['history']) && count($s['history']) === $s['hand'] - (int) ($s['phase'] === 'betting'));
        foreach ($s['history'] as $record) {
            State::require(is_array($record));
            State::shape($record, ['before' => [], 'contributions' => [], 'live' => [], 'hands' => [], 'board' => [], 'button' => '', 'awards' => [], 'pots' => []]);
            State::require($record['before'] === $balances);
            $computed = self::settlement($record, $ids);
            State::require($record['awards'] === $computed['awards'] && $record['pots'] === $computed['pots']);
            foreach ($ids as $id) {
                $balances[$id] += $record['awards'][$id] - $record['contributions'][$id];
            }
        }
        $chips = new ChipLedger($s['chips']);
        Validate::keys($s['chips'], ['pot', ...array_map(Seats::wallet(...), $ids)]);
        State::require($chips->total() === count($ids) * $g->setup->options['stack']);
        if ($s['phase'] === 'betting') {
            State::require($s['before'] === $balances && count(HoldemPlay::live($g)) > 1);
            State::require(in_array($s['actor'], Betting::pending($s['round'], $chips, HoldemPlay::live($g)), true));
            State::require($chips->balance('pot') === array_sum($s['contributions']));
        } else {
            $last = $s['history'][array_key_last($s['history'])];
            State::require($last['contributions'] === $s['contributions'] && $last['before'] === $s['before']
                && $last['live'] === HoldemPlay::live($g) && $last['board'] === $g->table->codes('board') && $last['button'] === $s['button']);
            foreach ($last['hands'] as $id => $cards) {
                State::require($cards === $g->table->codes(Seats::hand($id)));
            }
            State::require($chips->balance('pot') === 0);
            State::require(($s['phase'] === 'finished') === ($s['hand'] === $g->setup->options['hands'] || count(array_filter($balances)) < 2));
        }
        foreach ($ids as $id) {
            State::require($s['contributions'][$id] <= $s['before'][$id] && $s['round']['street'][$id] <= $s['contributions'][$id]);
            State::require($chips->balance(Seats::wallet($id)) === $balances[$id] - ($s['phase'] === 'betting' ? $s['contributions'][$id] : 0));
        }
    }
}
