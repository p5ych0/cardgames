<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Game;

use DomainException;
use InvalidArgumentException;
use P5ych0\CardGames\Support\Validate;

final readonly class GameView
{
    /** @var array<string, ActionDefinition> */
    public array $actions;

    /** @param list<string> $lines
     *  @param list<ActionDefinition> $actions Only actions available to this viewer.
     *  @param list<Score> $scores Only score components visible to this viewer.
     */
    public function __construct(
        public string $title,
        public string $phase,
        public GameStatus $status,
        public array $lines,
        array $actions = [],
        public array $scores = [],
        public ?GameResult $result = null,
        public ?StructuredGameView $structured = null,
        public ?RoundProgress $round = null,
    ) {
        Validate::text($title);
        Validate::id($phase);
        if (!array_is_list($lines) || !array_is_list($actions) || !array_is_list($scores)
            || ($status->isTerminal() && ($actions !== [] || $result === null))
            || (!$status->isTerminal() && $result !== null)
            || ($status->isTerminal() && $round?->requiresReady === true)
        ) {
            throw new InvalidArgumentException('Invalid game view or terminal result.');
        }
        foreach ($lines as $line) {
            if (!is_string($line)) {
                throw new InvalidArgumentException('View lines must be strings.');
            }
            Validate::text($line);
        }
        foreach ($scores as $score) {
            if (!$score instanceof Score) {
                throw new InvalidArgumentException('Expected structured scores.');
            }
        }
        $this->actions = $this->indexActions($actions);
    }

    private function indexActions(array $actions): array
    {
        $indexed = [];
        foreach ($actions as $action) {
            if (!$action instanceof ActionDefinition || isset($indexed[$action->id])) {
                throw new InvalidArgumentException('View actions must have unique IDs.');
            }
            $indexed[$action->id] = $action;
        }

        return $indexed;
    }

    public function action(string $id): ActionDefinition
    {
        return $this->actions[$id] ?? throw new DomainException('This action is not available to this participant now.');
    }
}
