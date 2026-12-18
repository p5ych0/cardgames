<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\TwentyOne;

use P5ych0\CardGames\Game\GameView;
use P5ych0\CardGames\Game\Viewer;
use P5ych0\CardGames\Games\Common\CardGame;
use P5ych0\CardGames\Games\Common\DealFlow;

final class TwentyOneGame extends CardGame
{
    public function view(Viewer $viewer): GameView
    {
        if ((new DealFlow($this))->pending()) {
            return (new DealFlow($this))->view($viewer, $this->state['blackjack'] ? 'Blackjack' : 'Ochko (21)');
        }
        return BankingView::render($this, $viewer);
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
