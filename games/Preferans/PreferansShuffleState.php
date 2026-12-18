<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\Preferans;

use P5ych0\CardGames\Components\Dealer;
use P5ych0\CardGames\Games\Common\DealFlow;
use P5ych0\CardGames\Games\Common\State;
use P5ych0\CardGames\Support\Validate;

final class PreferansShuffleState
{
    public static function validate(PreferansGame $game, array $playerIds): void
    {
        $state = $game->state;
        (new DealFlow($game))->validate($state['dealer'], PreferansSeats::cutter($playerIds, $state['dealer']), 4);
        $rounds = $game->dealer->snapshot()['rounds'];
        foreach ($rounds as $index => $round) {
            $seat = PreferansSeats::dealer($playerIds, $index + 1);
            DealFlow::requirePolicy($round, $seat, PreferansSeats::cutter($playerIds, $seat), 4, 28);
        }
        State::require($game->dealer->current()['shuffle'] === $state['shuffle_type']);
        State::require(($game->dealer->current()['cut'] ?? 0) === $state['cut']);
        $choices = $game->dealer->snapshot()['choices'];
        unset($choices[Dealer::HOUSE]);
        State::require($choices === $state['shuffle_choices']);
        Validate::keys($state['shuffle_choices'], $playerIds);
        $preferences = array_fill_keys($playerIds, '');
        foreach ($state['history'] as $index => $record) {
            $game->shufflers->require($record['shuffle_type']);
            State::require($rounds[$index]['seat'] === $record['dealer'] && $rounds[$index]['shuffle'] === $record['shuffle_type']
                && $rounds[$index]['cut'] === $record['cut']);
            $preferences[$record['dealer']] = $record['shuffle_type'];
        }
        if ($state['phase'] === 'shuffle') {
            State::require($state['shuffle_type'] === '');
        } else {
            $game->shufflers->require($state['shuffle_type']);
            $preferences[$state['dealer']] = $state['shuffle_type'];
        }
        State::require($state['shuffle_choices'] === $preferences);
    }
}
