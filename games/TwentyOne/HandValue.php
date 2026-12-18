<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\TwentyOne;

use P5ych0\CardGames\Games\Common\Cards;

final class HandValue
{
    /** @return array{total: int, soft: bool, natural: bool, golden: bool, bust: bool} */
    public static function of(array $cards, bool $blackjack, array $options, bool $split = false): array
    {
        $total = $aces = 0;
        foreach ($cards as $card) {
            $rank = Cards::rank($card);
            if ($rank === 14) {
                ++$aces;
                $total += 11;
            } else {
                $total += $blackjack ? min(10, $rank) : ($rank >= 11 ? $rank - 9 : $rank);
            }
        }
        $highAces = $aces;
        if ($blackjack || ($options['ace-low'] ?? false)) {
            while ($total > 21 && $highAces > 0) {
                $total -= 10;
                --$highAces;
            }
        }
        $golden = !$blackjack && ($options['golden-aces'] ?? false) && count($cards) === 2 && $aces === 2;

        return ['total' => $total, 'soft' => $highAces > 0, 'natural' => $blackjack && !$split && count($cards) === 2 && $total === 21,
            'golden' => $golden, 'bust' => !$golden && $total > 21];
    }

    /** Integer half-chip units; includes return of the player's stake. */
    public static function payout(array $hand, array $dealer, int $bet, bool $blackjack, array $options, string $status): int
    {
        if ($status === 'surrender') {
            return intdiv($bet, 2);
        }
        if ($hand['bust']) {
            return 0;
        }
        if ($blackjack) {
            if ($dealer['natural']) {
                return $hand['natural'] ? $bet : 0;
            }
            if ($hand['natural']) {
                return intdiv(5 * $bet, 2);
            }
        } elseif ($hand['golden'] || (($options['instant-21'] ?? false) && $hand['total'] === 21)) {
            return 2 * $bet;
        } elseif ($dealer['golden']) {
            return 0;
        }
        if ($dealer['bust'] || $hand['total'] > $dealer['total']) {
            return 2 * $bet;
        }
        if ($hand['total'] === $dealer['total']) {
            return $blackjack || ($options['ties'] ?? 'bank') === 'push' ? $bet : 0;
        }

        return 0;
    }
}
