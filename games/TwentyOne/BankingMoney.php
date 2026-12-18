<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\TwentyOne;

use P5ych0\CardGames\Components\ChipLedger;
use P5ych0\CardGames\Games\Common\Seats;

final readonly class BankingMoney
{
    public function __construct(private TwentyOneGame $game)
    {
    }

    public function bank(): string
    {
        $game = $this->game;
        return $game->state['blackjack'] ? 'bank' : Seats::wallet($game->state['banker']);
    }

    public function reserve(string $actor, int $bet, int $cover): void
    {
        $game = $this->game;
        $chips = new ChipLedger($game->state['chips']);
        $chips->transfer(Seats::wallet($actor), 'escrow', $bet);
        $chips->transfer($this->bank(), 'escrow', $cover);
        $game->state['chips'] = $chips->snapshot();
    }

    public function affordable(string $actor, int $bet, int $cover): bool
    {
        $game = $this->game;
        return $game->state['chips'][Seats::wallet($actor)] >= $bet && $game->state['chips'][$this->bank()] >= $cover;
    }

    public function maximum(string $actor): int
    {
        $game = $this->game;
        return min(
            $game->setup->options['max-bet'],
            intdiv($game->state['chips'][Seats::wallet($actor)], 2),
            intdiv($game->state['chips'][$this->bank()], $game->state['blackjack'] ? 3 : 2)
        );
    }

    public function settle(): void
    {
        $game = $this->game;
        $state = &$game->state;
        $record = BankingState::currentRecord($game);
        $paid = self::settlement($record, $state['blackjack'], $game->setup->options);
        $state['chips'] = $paid['after'];
        $state['history'][] = [...$record, ...$paid];
        $state['phase'] = $state['hand'] === $game->setup->options['hands'] || !$this->canContinue() ? 'finished' : 'between';
    }

    public function canContinue(): bool
    {
        $game = $this->game;
        $minimum = 2 * $game->setup->options['min-bet'];
        $funded = array_filter(Seats::ids($game->setup), static fn (string $id): bool => $game->state['chips'][Seats::wallet($id)] >= $minimum);

        return $game->state['blackjack'] ? $funded !== [] && $game->state['chips']['bank'] >= 3 * $game->setup->options['min-bet']
            : count($funded) >= 2 && ($game->setup->options['rotate-bank'] || $game->state['chips'][$this->bank()] >= $minimum);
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
