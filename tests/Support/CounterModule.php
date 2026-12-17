<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Support;

use InvalidArgumentException;
use P5ych0\CardGames\Game\Game;
use P5ych0\CardGames\Game\GameModule;
use P5ych0\CardGames\Game\GameView;

/** A deliberately unrelated game proves that routing and persistence are module-neutral. */
final class CounterModule implements GameModule, Game
{
    public function __construct(private int $value = 0, private readonly string $name = 'counter')
    {
    }

    public function id(): string
    {
        return $this->name;
    }

    public function title(): string
    {
        return 'Counter';
    }

    public function start(array $options = []): Game
    {
        return new self((int) ($options['initial'] ?? 0));
    }

    public function restore(array $state): Game
    {
        if (count($state) !== 1 || !is_int($state['value'] ?? null)) {
            throw new InvalidArgumentException('Invalid counter state.');
        }

        return new self($state['value']);
    }

    public function view(): GameView
    {
        return new GameView('Counter', ['Value: ' . $this->value], ['add' => 'Add one'], false);
    }

    public function act(string $action, array $arguments = []): void
    {
        if ($action !== 'add') {
            throw new InvalidArgumentException('Unknown counter action.');
        }
        $this->value += (int) ($arguments['amount'] ?? 1);
    }

    public function snapshot(): array
    {
        return ['value' => $this->value];
    }
}
