<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Game;

use InvalidArgumentException;

final class GameRegistry
{
    /** @var array<string, GameModule> */
    private array $modules = [];

    public function __construct(GameModule ...$modules)
    {
        foreach ($modules as $module) {
            $id = $module->id();
            if (preg_match('/\A[a-z][a-z0-9-]{0,31}\z/', $id) !== 1 || isset($this->modules[$id])) {
                throw new InvalidArgumentException('Game IDs must be unique lowercase names.');
            }
            $this->modules[$id] = $module;
        }
    }

    /** @return array<string, string> */
    public function available(): array
    {
        return array_map(static fn (GameModule $module): string => $module->title(), $this->modules);
    }

    public function singleId(): string
    {
        if (count($this->modules) !== 1) {
            throw new InvalidArgumentException('Choose a registered game with --game=ID. Run list to see the models.');
        }

        return array_key_first($this->modules);
    }

    /** @param array<string, string> $options */
    public function start(string $id, array $options = []): Session
    {
        return new Session($id, $this->module($id)->start($options));
    }

    public function restore(array $snapshot): Session
    {
        if (count($snapshot) !== 3 || ($snapshot['version'] ?? null) !== 1
            || !is_string($snapshot['game'] ?? null) || !is_array($snapshot['state'] ?? null)
        ) {
            throw new InvalidArgumentException('Invalid session checkpoint.');
        }

        return new Session($snapshot['game'], $this->module($snapshot['game'])->restore($snapshot['state']));
    }

    private function module(string $id): GameModule
    {
        return $this->modules[$id] ?? throw new InvalidArgumentException('Unknown game. Run list to see available games.');
    }
}
