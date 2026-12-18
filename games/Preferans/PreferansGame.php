<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\Preferans;

use P5ych0\CardGames\Components\Dealer;
use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Game\GameView;
use P5ych0\CardGames\Game\RefundableBeforePlay;
use P5ych0\CardGames\Game\Viewer;
use P5ych0\CardGames\Games\Common\CardGame;
use P5ych0\CardGames\Games\Common\CardTable;
use P5ych0\CardGames\Games\Common\Seats;
use P5ych0\CardGames\Runtime\GameServices;
use P5ych0\CardGames\Runtime\ShuffleCatalog;

final class PreferansGame extends CardGame implements RefundableBeforePlay
{
    public function canRefundOriginalContributions(): bool
    {
        return $this->state['hand'] === 1 && $this->state['bids'] === [] && $this->state['votes'] === []
            && in_array($this->state['phase'], ['shuffle', 'cut', 'deal', 'auction'], true);
    }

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
            'shuffle' => (new PreferansDeal($this))->shuffle($arguments['type']),
            'keep-shuffle' => (new PreferansDeal($this))->shuffle($this->state['shuffle_choices'][$actor]),
            'cut' => (new PreferansDeal($this))->cut($arguments['count']),
            'deal' => (new PreferansDeal($this))->give(),
            'next' => (new PreferansDeal($this))->prepare(true),
            'continue' => $this->state['votes'] = [],
            'end' => $this->voteToEnd($actor),
            'inspect-hand', 'return-whist', 'decline-whist' => (new PreferansDealerWhist($this))->act($action, $arguments),
            'bid' => (new PreferansPlay($this))->bid($actor, $arguments['contract']),
            'declare' => (new PreferansPlay($this))->declare($arguments['contract'], $arguments['discard']),
            'play' => (new PreferansPlay($this))->play($arguments['card']),
            'open', 'closed' => (new PreferansPlay($this))->begin($action === 'open'),
            default => $this->state['phase'] === 'auction'
                ? (new PreferansPlay($this))->bid($actor, 'pass') : (new PreferansPlay($this))->whist($actor, $action),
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
