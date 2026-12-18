<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\Holdem;

use P5ych0\CardGames\Game\StructuredGameView;

final readonly class HoldemProjection implements StructuredGameView
{
    public function __construct(
        public array $board,
        public ?string $actor,
        public int $pot,
        public array $stacks,
        public array $contributions,
        public ?string $viewerId,
        public array $ownCards,
        public int $callAmount,
        public ?int $minimumRaiseTo,
        public array $revealedHands = [],
        public array $initialStacks = [],
        public array $net = [],
    ) {
    }

    public function toArray(): array
    {
        return ['board' => $this->board, 'actor' => $this->actor, 'pot' => $this->pot, 'stacks' => $this->stacks,
            'contributions' => $this->contributions, 'viewer_id' => $this->viewerId, 'own_cards' => $this->ownCards,
            'call_amount' => $this->callAmount, 'minimum_raise_to' => $this->minimumRaiseTo, 'revealed_hands' => $this->revealedHands,
            'initial_stacks' => $this->initialStacks, 'net' => $this->net];
    }
}
