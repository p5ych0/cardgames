<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\TwentyOne;

use P5ych0\CardGames\Components\ChipLedger;
use P5ych0\CardGames\Games\Common\Seats;

final class BankingMoney
{
    public static function bank(TwentyOneGame $g): string
    {
        return $g->state['blackjack'] ? 'bank' : Seats::wallet($g->state['banker']);
    }

    public static function reserve(TwentyOneGame $g, string $actor, int $bet, int $cover): void
    {
        $chips = new ChipLedger($g->state['chips']);
        $chips->transfer(Seats::wallet($actor), 'escrow', $bet);
        $chips->transfer(self::bank($g), 'escrow', $cover);
        $g->state['chips'] = $chips->snapshot();
    }

    public static function affordable(TwentyOneGame $g, string $actor, int $bet, int $cover): bool
    {
        return $g->state['chips'][Seats::wallet($actor)] >= $bet && $g->state['chips'][self::bank($g)] >= $cover;
    }

    public static function maximum(TwentyOneGame $g, string $actor): int
    {
        return min($g->setup->options['max-bet'], intdiv($g->state['chips'][Seats::wallet($actor)], 2),
            intdiv($g->state['chips'][self::bank($g)], $g->state['blackjack'] ? 3 : 2));
    }

    public static function settle(TwentyOneGame $g): void
    {
        $s = &$g->state;
        $record = ['before' => $s['before'], 'banker' => $s['banker'], 'dealer' => $g->table->codes('dealer'), 'hands' => [], 'insurance' => $s['insurance']];
        foreach ($s['hands'] as $id => $hands) {
            $record['hands'][$id] = array_map(static fn (array $hand): array => [...$hand, 'cards' => $g->table->codes($hand['zone'])], $hands);
        }
        $paid = self::settlement($record, $s['blackjack'], $g->setup->options);
        $s['chips'] = $paid['after'];
        $s['history'][] = [...$record, ...$paid];
        $s['phase'] = $s['hand'] === $g->setup->options['hands'] || !self::canContinue($g) ? 'finished' : 'between';
    }

    public static function canContinue(TwentyOneGame $g): bool
    {
        $minimum = 2 * $g->setup->options['min-bet'];
        $funded = array_filter(Seats::ids($g->setup), static fn (string $id): bool => $g->state['chips'][Seats::wallet($id)] >= $minimum);

        return $g->state['blackjack'] ? $funded !== [] && $g->state['chips']['bank'] >= 3 * $g->setup->options['min-bet']
            : count($funded) >= 2 && ($g->setup->options['rotate-bank'] || $g->state['chips'][self::bank($g)] >= $minimum);
    }

    /** Rebuild exact transfers from independently checkable card outcomes. */
    public static function settlement(array $record, bool $blackjack, array $options): array
    {
        $chips = new ChipLedger($record['before']);
        $bank = $blackjack ? 'bank' : Seats::wallet($record['banker']);
        $dealer = HandValue::of($record['dealer'], $blackjack, $options);
        $payouts = [];
        foreach ($record['hands'] as $id => $hands) {
            $payouts[$id] = [];
            foreach ($hands as $hand) {
                $chips->transfer(Seats::wallet($id), 'escrow', $hand['bet']);
                $chips->transfer($bank, 'escrow', $hand['cover']);
            }
        }
        foreach ($record['insurance'] as $id => $insurance) {
            $chips->transfer(Seats::wallet($id), 'escrow', $insurance['bet']);
            $chips->transfer($bank, 'escrow', 2 * $insurance['bet']);
        }
        foreach ($record['hands'] as $id => $hands) {
            foreach ($hands as $hand) {
                $value = HandValue::of($hand['cards'], $blackjack, $options, $hand['split']);
                $paid = HandValue::payout($value, $dealer, $hand['bet'], $blackjack, $options, $hand['status']);
                $chips->transfer('escrow', Seats::wallet($id), $paid);
                $chips->transfer('escrow', $bank, $hand['bet'] + $hand['cover'] - $paid);
                $payouts[$id][] = $paid;
            }
        }
        foreach ($record['insurance'] as $id => $insurance) {
            $chips->transfer('escrow', $dealer['natural'] ? Seats::wallet($id) : $bank, 3 * $insurance['bet']);
        }

        return ['after' => $chips->snapshot(), 'payouts' => $payouts];
    }
}
