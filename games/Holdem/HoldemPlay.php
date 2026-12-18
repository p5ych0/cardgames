<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\Holdem;

use P5ych0\CardGames\Components\ChipLedger;
use P5ych0\CardGames\Games\Common\Seats;

final readonly class HoldemPlay
{
    public function __construct(private HoldemGame $game)
    {
    }

    public function deal(): void
    {
        $game = $this->game;
        $order = array_values(array_intersect(Seats::after(Seats::ids($game->setup), $game->state['button']), $game->state['active']));
        for ($round = 0; $round < 2; ++$round) {
            foreach ($order as $id) {
                $game->table->draw(Seats::hand($id));
            }
        }
        $this->applyRound(new BettingRound($game->state['before'], $game->state['button'], $game->setup->options));
    }

    public function action(string $actor, string $action, array $arguments): void
    {
        $game = $this->game;
        $round = HoldemTrace::replay($game);
        $round->act($actor, $action, $arguments['total'] ?? 0);
        $game->state['actions'][] = ['street' => $game->state['street'], 'actor' => $actor, 'action' => $action, 'total' => $arguments['total'] ?? 0];
        $this->applyRound($round);
    }

    private function applyRound(BettingRound $round): void
    {
        $game = $this->game;
        $game->state = [...$game->state, ...$round->snapshot(), 'phase' => 'betting'];
        $size = ['preflop' => 0, 'flop' => 3, 'turn' => 4, 'river' => 5][$game->state['street']];
        while (count($game->table->ids('board')) < $size) {
            $game->table->burn();
            $game->table->draw('board', $game->table->ids('board') === [] ? 3 : 1);
        }
        if ($round->terminal()) {
            $this->settle();
        }
    }

    public function live(): array
    {
        $game = $this->game;
        return array_values(array_diff($game->state['active'], $game->state['folded']));
    }

    private function settle(): void
    {
        $game = $this->game;
        $state = &$game->state;
        $record = ['before' => $state['before'], 'contributions' => $state['contributions'], 'live' => $this->live(),
            'hands' => [], 'board' => $game->table->codes('board'), 'button' => $state['button']];
        foreach ($record['live'] as $id) {
            $record['hands'][$id] = $game->table->codes(Seats::hand($id));
        }
        $settled = HoldemRules::settlement($record, Seats::ids($game->setup));
        $chips = new ChipLedger($state['chips']);
        foreach ($settled['awards'] as $id => $amount) {
            $chips->transfer('pot', Seats::wallet($id), $amount);
        }
        $state['history'][] = [...$record, ...$settled];
        $state['chips'] = $chips->snapshot();
        $funded = count(array_filter($state['chips'], static fn (int $amount): bool => $amount > 0));
        $state['phase'] = $state['hand'] >= $game->setup->options['hands'] || $funded < 2 ? 'finished' : 'between';
    }
}
