<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\Common;

use P5ych0\CardGames\Game\Game;
use P5ych0\CardGames\Components\Dealer;
use P5ych0\CardGames\Game\GameCommand;
use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Game\Viewer;
use P5ych0\CardGames\Runtime\GameServices;

/** Shared model plumbing only; the host still knows no particular game rules. */
abstract class CardGame implements Game
{
    public readonly Dealer $dealer;

    public function __construct(
        public readonly GameSetup $setup,
        public readonly GameServices $services,
        public readonly CardTable $table,
        public array $state,
        ?Dealer $dealer = null,
    ) {
        $this->dealer = $dealer ?? new Dealer(Seats::ids($setup));
    }

    final public function snapshot(): array
    {
        return ['table' => $this->table->snapshot(), 'state' => $this->state, 'dealer' => $this->dealer->snapshot()];
    }

    final public function act(GameCommand $command): void
    {
        $this->setup->player($command->actor);
        $action = $this->view(new Viewer($command->actor))->action($command->action);
        $arguments = $action->input->normalize($command->arguments);
        $this->apply($command->actor, $command->action, $arguments);
    }

    abstract protected function apply(string $actor, string $action, array $arguments): void;
}
