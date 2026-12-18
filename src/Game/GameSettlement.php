<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Game;

use DomainException;
use InvalidArgumentException;
use OverflowException;
use P5ych0\CardGames\Support\Validate;

/** Final model-computed balances, not award-recipient lists or incremental profits. */
final readonly class GameSettlement
{
    /** @param array<string, ChipBalance> $players @param list<Score> $scores */
    public function __construct(
        public string $outcome,
        public array $players = [],
        public ?ChipBalance $house = null,
        public ChipUnit $unit = ChipUnit::Whole,
        public array $scores = [],
    ) {
        Validate::id($outcome);
        Validate::ids(array_keys($players));
        if (!array_is_list($scores)) {
            throw new InvalidArgumentException('Final game scores must be a list.');
        }
        foreach ($scores as $score) {
            if (!$score instanceof Score) {
                throw new InvalidArgumentException('Final game scores must use structured exact values.');
            }
        }
        $this->conservation();
    }

    public static function scoreOnly(GameView $view): self
    {
        if (!$view->status->isTerminal() || $view->result === null) {
            throw new DomainException('The game has no final settlement yet.');
        }

        return new self($view->result->outcome, scores: $view->scores);
    }

    private function conservation(): void
    {
        $initial = $remaining = 0;
        $balances = [...array_values($this->players), ...($this->house === null ? [] : [$this->house])];
        foreach ($balances as $balance) {
            if (!$balance instanceof ChipBalance) {
                throw new InvalidArgumentException('A final chip balance is required for each player.');
            }
            if ($balance->initial > PHP_INT_MAX - $initial || $balance->remaining > PHP_INT_MAX - $remaining) {
                throw new OverflowException('Final game totals exceed the integer range.');
            }
            $initial += $balance->initial;
            $remaining += $balance->remaining;
        }
        if ($initial !== $remaining || ($this->house !== null && $this->players === [])) {
            throw new InvalidArgumentException('Player and house balances do not conserve the initial supply.');
        }
    }
}
