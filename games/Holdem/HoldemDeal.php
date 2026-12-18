<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\Holdem;

use P5ych0\CardGames\Components\ChipLedger;
use P5ych0\CardGames\Components\Dealer;
use P5ych0\CardGames\Games\Common\DealFlow;
use P5ych0\CardGames\Games\Common\Seats;
use P5ych0\CardGames\Games\Common\State;

final readonly class HoldemDeal
{
    public function __construct(private HoldemGame $game)
    {
    }

    public function prepare(bool $next): void
    {
        $game = $this->game;
        $state = &$game->state;
        $ids = Seats::ids($game->setup);
        $chips = new ChipLedger($state['chips']);
        $state['active'] = array_values(array_filter($ids, static fn (string $id): bool => $chips->balance(Seats::wallet($id)) > 0));
        if ($next) {
            ++$state['hand'];
            $state['button'] = Seats::next($ids, $state['button'], $state['active']);
        }
        $state['before'] = array_combine($ids, array_map(static fn (string $id): int => $chips->balance(Seats::wallet($id)), $ids));
        $state['folded'] = [];
        $state['actions'] = [];
        $state['contributions'] = array_fill_keys($ids, 0);
        $state['round'] = Betting::initial($ids, $game->setup->options['big-blind'], true);
        $state['street'] = 'preflop';
        [$seat, $cutter, $automatic] = $this->policy();
        if ((new DealFlow($game))->prepare($seat, $cutter, 4, $automatic)) {
            (new HoldemPlay($game))->deal();
        }
    }

    private function policy(): array
    {
        $game = $this->game;
        $house = $game->setup->options['dealer'] === 'house';
        $button = $game->state['button'];
        $cutter = $game->setup->options['cut'] ? DealFlow::previousSeat($game->state['active'], $button) : null;

        return [$house ? Dealer::HOUSE : $button, $cutter, $house ? $game->setup->options['shuffle'] : null];
    }

    public function validate(): void
    {
        $game = $this->game;
        [$seat, $cutter, $automatic] = $this->policy();
        (new DealFlow($game))->validate($seat, $cutter, 4, $automatic);
        $ids = Seats::ids($game->setup);
        $button = $ids[0];
        $balances = $game->setup->initialStacks->amounts;
        foreach ($game->dealer->snapshot()['rounds'] as $index => $round) {
            if ($index > 0) {
                $record = $game->state['history'][$index - 1];
                State::require($record['button'] === $button);
                foreach ($ids as $id) {
                    $balances[$id] += $record['awards'][$id] - $record['contributions'][$id];
                }
                $button = Seats::next($ids, $button, array_keys(array_filter($balances)));
            }
            $active = array_keys(array_filter($balances));
            $cutBy = $game->setup->options['cut'] ? DealFlow::previousSeat($active, $button) : null;
            DealFlow::requirePolicy($round, $automatic === null ? $button : Dealer::HOUSE, $cutBy, 4, 48, $automatic);
        }
        State::require($game->state['button'] === $button && $game->state['active'] === array_keys(array_filter($balances)));
    }

    public function validatePending(array $balances): void
    {
        $game = $this->game;
        $state = $game->state;
        $ids = Seats::ids($game->setup);
        State::integer($state['hand'], 1, $game->setup->options['hands']);
        $active = array_keys(array_filter($balances));
        State::require(count($active) >= 2 && $state['active'] === $active && in_array($state['button'], $active, true));
        $expected = [...HoldemRules::initial($game->setup), 'history' => $state['history'], 'hand' => $state['hand'],
            'button' => $state['button'], 'actor' => $state['actor'], 'phase' => $state['phase'], 'active' => $active,
            'before' => $balances, 'contributions' => array_fill_keys($ids, 0),
            'round' => Betting::initial($ids, $game->setup->options['big-blind'], true),
            'chips' => ['pot' => 0, ...array_combine(array_map(Seats::wallet(...), $ids), array_values($balances))]];
        State::require($state === $expected);
    }
}
