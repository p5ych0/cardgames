<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Game;

final class Session
{
    public function __construct(public readonly string $gameId, private readonly Game $game)
    {
    }

    private function __clone(): void
    {
    }

    public function view(): GameView
    {
        return $this->game->view();
    }

    /** @param array<string, string> $arguments */
    public function act(string $action, array $arguments = []): void
    {
        $this->game->act($action, $arguments);
    }

    /** One coherent private checkpoint for every deck and every piece of game state. */
    public function snapshot(): array
    {
        return ['version' => 1, 'game' => $this->gameId, 'state' => $this->game->snapshot()];
    }
}
