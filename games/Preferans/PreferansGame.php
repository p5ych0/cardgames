<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\Preferans;

use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Components\Dealer;
use P5ych0\CardGames\Games\Common\Seats;
use P5ych0\CardGames\Game\GameView;
use P5ych0\CardGames\Game\Viewer;
use P5ych0\CardGames\Games\Common\CardGame;
use P5ych0\CardGames\Games\Common\CardTable;
use P5ych0\CardGames\Runtime\GameServices;
use P5ych0\CardGames\Runtime\ShuffleCatalog;

final class PreferansGame extends CardGame
{
    public function __construct(
        GameSetup $setup,
        GameServices $services,
        CardTable $table,
        array $state,
        public readonly ShuffleCatalog $shufflers,
        ?Dealer $dealer = null,
    ) {
        parent::__construct($setup, $services, $table, $state, $dealer ?? new Dealer(Seats::ids($setup), $shufflers));
    }

    public function view(Viewer $viewer): GameView
    {
        return PreferansView::render($this, $viewer);
    }

    protected function apply(string $actor, string $action, array $arguments): void
    {
        match ($action) {
            'shuffle' => PreferansDeal::shuffle($this, $arguments['type']),
            'keep-shuffle' => PreferansDeal::shuffle($this, $this->state['shuffle_choices'][$actor]),
            'cut' => PreferansDeal::cut($this, $arguments['count']),
            'deal' => PreferansDeal::give($this),
            'next' => PreferansDeal::prepare($this, true),
            'continue' => $this->state['votes'] = [],
            'end' => $this->voteToEnd($actor),
            'bid' => PreferansPlay::bid($this, $actor, $arguments['contract']),
            'declare' => PreferansPlay::declare($this, $arguments['contract'], $arguments['discard']),
            'play' => PreferansPlay::play($this, $arguments['card']),
            'open', 'closed' => PreferansPlay::begin($this, $action === 'open'),
            default => $this->state['phase'] === 'auction'
                ? PreferansPlay::bid($this, $actor, 'pass') : PreferansPlay::whist($this, $actor, $action),
        };
    }

    private function voteToEnd(string $actor): void
    {
        $this->state['votes'][] = $actor;
        if (count($this->state['votes']) === count($this->setup->players)) {
            $this->state['ended_early'] = true;
            $this->state['phase'] = 'finished';
        }
    }
}
