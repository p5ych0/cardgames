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
        if (DealFlow::pending($this)) {
            return DealFlow::view($this, $viewer, $this->state['blackjack'] ? 'Blackjack' : 'Ochko (21)');
        }
        return BankingView::render($this, $viewer);
    }

    protected function apply(string $actor, string $action, array $arguments): void
    {
        if (DealFlow::pending($this)) {
            if (DealFlow::act($this, $actor, $action, $arguments)) {
                BankingPlay::beginBetting($this);
            }

            return;
        }
        match ($action) {
            'next' => BankingPlay::round($this, true),
            'bet', 'sit-out' => BankingPlay::bet($this, $actor, $arguments['amount'] ?? null),
            'insure', 'decline' => BankingPlay::insure($this, $actor, $action === 'insure'),
            default => BankingPlay::play($this, $actor, $action),
        };
    }
}
