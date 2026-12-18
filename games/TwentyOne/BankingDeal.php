<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\TwentyOne;

use P5ych0\CardGames\Components\Dealer;
use P5ych0\CardGames\Games\Common\DealFlow;
use P5ych0\CardGames\Games\Common\Seats;
use P5ych0\CardGames\Games\Common\State;

final class BankingDeal
{
    public static function policy(TwentyOneGame $game): array
    {
        $ids = Seats::ids($game->setup);
        $blackjack = $game->state['blackjack'];
        $seat = $blackjack ? Dealer::HOUSE : $game->state['banker'];
        $cutter = $blackjack ? $ids[($game->state['hand'] - 1) % count($ids)] : DealFlow::previousSeat($ids, $seat);

        return [$seat, $game->setup->options['cut'] ? $cutter : null, $blackjack ? $game->setup->options['shuffle'] : null];
    }

    public static function validate(TwentyOneGame $game): void
    {
        [$seat, $cutter, $automatic] = self::policy($game);
        DealFlow::validate($game, $seat, $cutter, 1, $automatic);
        self::assignments($game);
        if (DealFlow::pending($game)) {
            State::require($game->state['pending'] === $game->state['order']);
            State::require($game->state['hands'] === array_fill_keys(Seats::ids($game->setup), []));
            State::require($game->state['insurance'] === [] && $game->state['hand_index'] === 0);
        }
    }

    private static function assignments(TwentyOneGame $game): void
    {
        $ids = Seats::ids($game->setup);
        $banker = $ids[0];
        $blackjack = $game->state['blackjack'];
        foreach ($game->dealer->snapshot()['rounds'] as $index => $round) {
            if ($index > 0 && !$blackjack) {
                $record = $game->state['history'][$index - 1];
                State::require($record['banker'] === $banker);
                if ($game->setup->options['rotate-bank']) {
                    $eligible = array_values(array_filter($ids, static fn (string $id): bool
                        => $record['after'][Seats::wallet($id)] >= 2 * $game->setup->options['min-bet']));
                    $banker = Seats::next($ids, $banker, $eligible);
                }
            }
            $cutBy = $blackjack ? $ids[$index % count($ids)] : DealFlow::previousSeat($ids, $banker);
            DealFlow::requirePolicy(
                $round,
                $blackjack ? Dealer::HOUSE : $banker,
                $game->setup->options['cut'] ? $cutBy : null,
                1,
                ($blackjack ? 52 * $game->setup->options['decks'] : 36) - 1,
                $blackjack ? $game->setup->options['shuffle'] : null
            );
        }
        State::require($blackjack || $game->state['banker'] === $banker);
    }
}
