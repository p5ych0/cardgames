<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\Durak;

use P5ych0\CardGames\Games\Common\DealFlow;
use P5ych0\CardGames\Games\Common\Seats;
use P5ych0\CardGames\Games\Common\State;

final readonly class DurakDeal
{
    public function __construct(private DurakGame $game)
    {
    }

    public function prepare(bool $next): void
    {
        $game = $this->game;
        $history = $game->state['history'];
        $hand = $game->state['hand'] + (int) $next;
        $game->state = [...DurakRules::initial($game->setup, $game->state['transfer']), 'history' => $history, 'hand' => $hand];
        $dealer = $this->seat();
        $cutter = $game->setup->options['cut'] ? DealFlow::previousSeat(Seats::ids($game->setup), $dealer) : null;
        (new DealFlow($game))->prepare($dealer, $cutter);
    }

    public function seat(): string
    {
        $game = $this->game;
        $ids = Seats::ids($game->setup);
        $dealer = $ids[array_key_last($ids)];
        foreach (array_slice($game->state['history'], 0, $game->state['hand'] - 1) as $loser) {
            $dealer = $game->setup->options['dealer-order'] === 'loser' && $loser !== ''
                ? $loser : Seats::next($ids, $dealer, $ids);
        }

        return $dealer;
    }

    public function validate(): void
    {
        $game = $this->game;
        $this->history();
        $dealer = $this->seat();
        $cutter = $game->setup->options['cut'] ? DealFlow::previousSeat(Seats::ids($game->setup), $dealer) : null;
        (new DealFlow($game))->validate($dealer, $cutter);
        if ((new DealFlow($game))->pending()) {
            $state = $game->state;
            $expected = [...DurakRules::initial($game->setup, $state['transfer']), 'history' => $state['history'],
                'hand' => $state['hand'], 'phase' => $state['phase'], 'actor' => $state['actor']];
            State::require($state === $expected);
        }
    }
    private function history(): void
    {
        $game = $this->game;
        $state = $game->state;
        State::integer($state['hand'], 1, $game->setup->options['hands']);
        $boundary = in_array($state['phase'], ['between', 'finished'], true);
        State::require(array_is_list($state['history']) && count($state['history']) === $state['hand'] - (int) !$boundary);
        foreach ($state['history'] as $loser) {
            State::require($loser === '' || in_array($loser, Seats::ids($game->setup), true));
        }
        $ids = Seats::ids($game->setup);
        $seat = $ids[array_key_last($ids)];
        foreach ($game->dealer->snapshot()['rounds'] as $index => $round) {
            if ($index > 0) {
                $loser = $game->state['history'][$index - 1] ?? null;
                State::require($loser === '' || in_array($loser, $ids, true));
                $seat = $game->setup->options['dealer-order'] === 'loser' && $loser !== ''
                    ? $loser : Seats::next($ids, $seat, $ids);
            }
            $cutter = $game->setup->options['cut'] ? DealFlow::previousSeat($ids, $seat) : null;
            DealFlow::requirePolicy($round, $seat, $cutter, 1, (int) $game->setup->options['pack'] - 1);
        }
    }

}
