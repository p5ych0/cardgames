<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\TwentyOne;

use P5ych0\CardGames\Components\ChipLedger;
use P5ych0\CardGames\Games\Common\Seats;

final class BankingMoney
{
    public static function bank(TwentyOneGame $game): string
    {
        return $game->state['blackjack'] ? 'bank' : Seats::wallet($game->state['banker']);
    }

    public static function reserve(TwentyOneGame $game, string $actor, int $bet, int $cover): void
    {
        $chips = new ChipLedger($game->state['chips']);
        $chips->transfer(Seats::wallet($actor), 'escrow', $bet);
        $chips->transfer(self::bank($game), 'escrow', $cover);
        $game->state['chips'] = $chips->snapshot();
    }

    public static function affordable(TwentyOneGame $game, string $actor, int $bet, int $cover): bool
    {
        return $game->state['chips'][Seats::wallet($actor)] >= $bet && $game->state['chips'][self::bank($game)] >= $cover;
    }

    public static function maximum(TwentyOneGame $game, string $actor): int
    {
        return min(
            $game->setup->options['max-bet'],
            intdiv($game->state['chips'][Seats::wallet($actor)], 2),
            intdiv($game->state['chips'][self::bank($game)], $game->state['blackjack'] ? 3 : 2)
        );
    }

    public static function settle(TwentyOneGame $game): void
    {
        $state = &$game->state;
        $record = ['before' => $state['before'], 'banker' => $state['banker'], 'dealer' => $game->table->codes('dealer'), 'hands' => [], 'insurance' => $state['insurance']];
        foreach ($state['hands'] as $id => $hands) {
            $record['hands'][$id] = array_map(static fn (array $hand): array => [...$hand, 'cards' => $game->table->codes($hand['zone'])], $hands);
        }
        $paid = self::settlement($record, $state['blackjack'], $game->setup->options);
        $state['chips'] = $paid['after'];
        $state['history'][] = [...$record, ...$paid];
        $state['phase'] = $state['hand'] === $game->setup->options['hands'] || !self::canContinue($game) ? 'finished' : 'between';
    }

    public static function canContinue(TwentyOneGame $game): bool
    {
        $minimum = 2 * $game->setup->options['min-bet'];
        $funded = array_filter(Seats::ids($game->setup), static fn (string $id): bool => $game->state['chips'][Seats::wallet($id)] >= $minimum);

        return $game->state['blackjack'] ? $funded !== [] && $game->state['chips']['bank'] >= 3 * $game->setup->options['min-bet']
            : count($funded) >= 2 && ($game->setup->options['rotate-bank'] || $game->state['chips'][self::bank($game)] >= $minimum);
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
