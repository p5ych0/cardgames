<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\TwentyOne;

use P5ych0\CardGames\Components\ChipLedger;
use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Games\Common\Seats;
use P5ych0\CardGames\Games\Common\State;
use P5ych0\CardGames\Support\Validate;

final class BankingState
{
    public static function initial(GameSetup $setup, bool $blackjack): array
    {
        $ids = Seats::ids($setup);
        $chips = ['escrow' => 0, ...array_fill_keys(array_map(Seats::wallet(...), $ids), 2 * $setup->options['stack'])];
        if ($blackjack) {
            $chips['bank'] = 2 * $setup->options['bank'];
        }

        return ['blackjack' => $blackjack, 'phase' => 'betting', 'hand' => 1, 'hand_index' => 0,
            'banker' => $blackjack ? '' : $ids[0], 'actor' => $ids[0], 'chips' => $chips, 'before' => $chips,
            'order' => [], 'pending' => [], 'hands' => [], 'insurance' => [], 'history' => []];
    }

    public static function validate(TwentyOneGame $g, bool $blackjack): void
    {
        $s = $g->state;
        $ids = Seats::ids($g->setup);
        $initial = self::initial($g->setup, $blackjack);
        State::shape($s, $initial);
        State::require($s['blackjack'] === $blackjack && in_array($s['phase'], ['betting', 'insurance', 'player', 'bank', 'between', 'finished'], true));
        State::require($blackjack ? $s['banker'] === '' && $s['phase'] !== 'bank' : in_array($s['banker'], $ids, true));
        State::require(in_array($s['actor'], $ids, true));
        State::integer($s['hand'], 1, $g->setup->options['hands']);
        State::integer($s['hand_index'], 0, ($g->setup->options['max-split-hands'] ?? 1) - 1);
        $order = $blackjack ? $ids : array_values(array_filter(Seats::after($ids, $s['banker']), static fn (string $id): bool => $id !== $s['banker']));
        State::require($s['order'] === $order);
        State::subset($s['pending'], $order);
        State::require($s['pending'] === array_values(array_intersect($order, $s['pending'])));
        $chips = new ChipLedger($s['chips']);
        Validate::keys($s['chips'], array_keys($initial['chips']));
        State::require($chips->total() === array_sum($initial['chips']));
        $boundary = in_array($s['phase'], ['between', 'finished'], true);
        State::require(array_is_list($s['history']) && count($s['history']) === $s['hand'] - (int) !$boundary);
        $balances = $initial['chips'];
        foreach ($s['history'] as $record) {
            State::require(is_array($record));
            State::shape($record, ['before' => [], 'banker' => '', 'dealer' => [], 'hands' => [], 'insurance' => [], 'after' => [], 'payouts' => []]);
            State::require($record['before'] === $balances);
            self::record($g, $record, true, true);
            $computed = BankingMoney::settlement($record, $blackjack, $g->setup->options);
            State::require($record['after'] === $computed['after'] && $record['payouts'] === $computed['payouts']);
            $balances = $computed['after'];
        }
        $record = ['before' => $s['before'], 'banker' => $s['banker'], 'dealer' => $g->table->codes('dealer'), 'hands' => [], 'insurance' => $s['insurance']];
        Validate::keys($s['hands'], $ids);
        foreach ($s['hands'] as $id => $hands) {
            State::require(is_array($hands) && array_is_list($hands));
            $record['hands'][$id] = [];
            foreach ($hands as $hand) {
                State::require(is_array($hand) && is_string($hand['zone'] ?? null));
                $record['hands'][$id][] = [...$hand, 'cards' => $g->table->codes($hand['zone'])];
            }
        }
        self::record($g, $record, $s['phase'] !== 'betting', $boundary);
        $used = [];
        foreach ($record['hands'] as $hands) {
            foreach ($hands as $hand) {
                $used[] = $hand['zone'];
            }
        }
        foreach ($g->table->snapshot()['zones'] as $zone => $cards) {
            State::require($zone === 'dealer' || in_array($zone, $used, true) || $cards === []);
        }
        State::require($g->table->deck->discarded() === []);
        if ($boundary) {
            $last = $s['history'][array_key_last($s['history'])];
            State::require($record === array_diff_key($last, ['after' => true, 'payouts' => true]) && $s['chips'] === $balances);
            State::require(($s['phase'] === 'finished') === ($s['hand'] === $g->setup->options['hands'] || !BankingMoney::canContinue($g)));
        } else {
            State::require($s['before'] === $balances);
            $reserved = new ChipLedger($balances);
            foreach ($s['hands'] as $id => $hands) {
                foreach ($hands as $hand) {
                    $reserved->transfer(Seats::wallet($id), 'escrow', $hand['bet']);
                    $reserved->transfer(BankingMoney::bank($g), 'escrow', $hand['cover']);
                }
            }
            foreach ($s['insurance'] as $id => $insurance) {
                $reserved->transfer(Seats::wallet($id), 'escrow', $insurance['bet']);
                $reserved->transfer(BankingMoney::bank($g), 'escrow', 2 * $insurance['bet']);
            }
            State::require($reserved->snapshot() === $s['chips']);
        }
        if (in_array($s['phase'], ['betting', 'insurance'], true)) {
            State::require($s['pending'] !== [] && $s['actor'] === $s['pending'][0]);
            if ($s['phase'] === 'insurance') {
                State::require($blackjack && $g->setup->options['insurance'] && substr($record['dealer'][0], 1) === 'A');
            } else {
                foreach ($s['pending'] as $id) {
                    State::require($s['hands'][$id] === []);
                }
            }
        } elseif ($s['phase'] === 'player') {
            $ready = [];
            foreach ($order as $id) {
                foreach ($s['hands'][$id] as $index => $hand) {
                    if ($hand['status'] === 'ready') {
                        $ready[] = [$id, $index];
                    }
                }
            }
            State::require($s['pending'] === [] && ($ready[0] ?? null) === [$s['actor'], $s['hand_index']]);
        } elseif ($s['phase'] === 'bank') {
            State::require($s['actor'] === $s['banker']);
            foreach ($s['hands'] as $hands) {
                foreach ($hands as $hand) {
                    State::require($hand['status'] !== 'ready');
                }
            }
        }
    }

    private static function record(TwentyOneGame $g, array $record, bool $dealt, bool $settled): void
    {
        $s = $g->state;
        $ids = Seats::ids($g->setup);
        State::require($s['blackjack'] ? $record['banker'] === '' : in_array($record['banker'], $ids, true));
        Validate::keys($record['hands'], $ids);
        $cards = $record['dealer'];
        State::require(is_array($cards) && array_is_list($cards));
        $occupied = [];
        foreach ($record['hands'] as $id => $hands) {
            State::require(is_array($hands) && array_is_list($hands) && count($hands) <= ($g->setup->options['max-split-hands'] ?? 1));
            State::require($id !== $record['banker'] || $hands === []);
            foreach ($hands as $hand) {
                State::require(is_array($hand));
                State::shape($hand, ['zone' => '', 'bet' => 0, 'cover' => 0, 'split' => false, 'aces' => false, 'doubled' => false, 'status' => '', 'cards' => []]);
                $allowed = [];
                for ($i = 0; $i < ($g->setup->options['max-split-hands'] ?? 1); ++$i) {
                    $allowed[] = Seats::hand($id) . '-' . $i;
                }
                State::require(in_array($hand['zone'], $allowed, true) && !in_array($hand['zone'], $occupied, true));
                $occupied[] = $hand['zone'];
                State::integer($hand['bet'], 2 * $g->setup->options['min-bet'], 4 * $g->setup->options['max-bet']);
                State::integer($hand['cover'], $hand['bet'], intdiv(3 * $hand['bet'], 2));
                State::require($hand['bet'] % 2 === 0 && in_array($hand['status'], ['ready', 'stand', 'bust', 'surrender'], true));
                State::require(!$hand['aces'] || $hand['split']);
                State::require($s['blackjack'] || (!$hand['split'] && !$hand['aces'] && !$hand['doubled'] && $hand['status'] !== 'surrender'));
                State::require(array_is_list($hand['cards']) && ($dealt ? count($hand['cards']) >= ($s['blackjack'] ? 2 : 1) : $hand['cards'] === []));
                $cards = [...$cards, ...$hand['cards']];
            }
        }
        $copies = $g->setup->options['decks'] ?? 1;
        foreach ($cards as $card) {
            State::require(is_string($card) && preg_match($s['blackjack'] ? '/\A[SHDC][2-9+JQKA]\z/' : '/\A[SHDC][6-9+JQKA]\z/', $card) === 1);
        }
        State::require($cards === [] || max(array_count_values($cards)) <= $copies);
        foreach ($record['insurance'] as $id => $insurance) {
            State::require($s['blackjack'] && $g->setup->options['insurance'] && is_array($insurance) && isset($record['hands'][$id][0]));
            State::shape($insurance, ['bet' => 0]);
            State::integer($insurance['bet'], 1, $g->setup->options['max-bet']);
        }
        BankingValidation::hands($record, $s['blackjack'], $g->setup->options, $dealt, $settled);
    }
}
