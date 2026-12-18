<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\TwentyOne;

use P5ych0\CardGames\Game\ChipBalance;
use P5ych0\CardGames\Game\ChipUnit;
use P5ych0\CardGames\Game\GameSettlement;
use P5ych0\CardGames\Game\GameView;
use P5ych0\CardGames\Game\ProvidesSettlement;
use P5ych0\CardGames\Game\RefundableBeforePlay;
use P5ych0\CardGames\Game\Viewer;
use P5ych0\CardGames\Games\Common\CardGame;
use P5ych0\CardGames\Games\Common\DealFlow;
use P5ych0\CardGames\Games\Common\Seats;

final class TwentyOneGame extends CardGame implements ProvidesSettlement, RefundableBeforePlay
{
    public function canRefundOriginalContributions(): bool
    {
        return $this->state['history'] === [] && $this->state['pending'] === $this->state['order']
            && $this->state['hands'] === array_fill_keys(Seats::ids($this->setup), []);
    }

    public function view(Viewer $viewer): GameView
    {
        if ((new DealFlow($this))->pending()) {
            return (new DealFlow($this))->view($viewer, $this->state['blackjack'] ? 'Blackjack' : 'Ochko (21)');
        }
        return BankingView::render($this, $viewer);
    }

    public function settlement(): GameSettlement
    {
        $final = GameSettlement::scoreOnly($this->view(new Viewer()));
        $players = [];
        foreach ($this->setup->players as $player) {
            $players[$player->id] = new ChipBalance(2 * $this->setup->options['stack'], $this->state['chips'][Seats::wallet($player->id)]);
        }
        $house = $this->state['blackjack'] ? new ChipBalance(2 * $this->setup->options['bank'], $this->state['chips']['bank']) : null;

        return new GameSettlement($final->outcome, $players, $house, ChipUnit::Half, $final->scores);
    }

    protected function apply(string $actor, string $action, array $arguments): void
    {
        if ((new DealFlow($this))->pending()) {
            if ((new DealFlow($this))->act($actor, $action, $arguments)) {
                (new BankingPlay($this))->beginBetting();
            }

            return;
        }
        match ($action) {
            'next' => (new BankingPlay($this))->round(true),
            'bet', 'sit-out' => (new BankingPlay($this))->bet($actor, $arguments['amount'] ?? null),
            'insure', 'decline' => (new BankingPlay($this))->insure($actor, $action === 'insure'),
            default => (new BankingPlay($this))->play($actor, $action),
        };
    }
}
