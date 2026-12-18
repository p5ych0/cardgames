<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Game;

use DomainException;
use P5ych0\CardGames\Runtime\GameServices;
use RuntimeException;

final class Session
{
    public const int SNAPSHOT_VERSION = 1;

    public readonly string $gameId;

    private bool $acting = false;

    /** Instances are constructed by GameRegistry after identity/setup validation. */
    public function __construct(
        private readonly GameModule $module,
        public readonly GameDefinition $definition,
        public readonly GameSetup $setup,
        private GameServices $services,
        private Game $game,
        private int $revision = 0,
    ) {
        $this->gameId = $definition->identity->id;
    }

    private function __clone(): void
    {
    }

    public function revision(): int
    {
        return $this->revision;
    }

    public function view(Viewer $viewer): GameView
    {
        if ($viewer->playerId !== null) {
            $this->setup->player($viewer->playerId);
        }
        // Projections cannot advance the saved game or its random stream.
        $copy = GameRestorer::restore($this->module, $this->setup, $this->game->snapshot(), $this->services->copy());
        $view = $copy->view($viewer);
        if ($viewer->playerId === null && $view->actions !== []) {
            throw new DomainException('Spectator views cannot offer player actions.');
        }

        return $view;
    }

    public function act(GameCommand $command): void
    {
        if ($this->acting) {
            throw new DomainException('A command is already in progress for this session. Retry from a fresh view.');
        }
        $this->acting = true;
        try {
            $this->commit($command);
        } finally {
            $this->acting = false;
        }
    }

    private function commit(GameCommand $command): void
    {
        if ($command->expectedRevision !== $this->revision) {
            throw new DomainException('The session changed. Read the current view before submitting another command.');
        }
        if ($this->revision === PHP_INT_MAX) {
            throw new RuntimeException('The session revision limit has been reached.');
        }
        $this->setup->player($command->actor);
        $action = $this->view(new Viewer($command->actor))->action($command->action);
        $arguments = $action->input->normalize($command->arguments);
        $services = $this->services->copy();
        $candidate = GameRestorer::restore($this->module, $this->setup, $this->game->snapshot(), $services);
        $candidate->act(new GameCommand($command->actor, $command->action, $command->expectedRevision, $arguments));
        // Validate the new state before committing either it or its random stream.
        $validatedServices = $services->copy();
        $validated = GameRestorer::restore($this->module, $this->setup, $candidate->snapshot(), $validatedServices);
        $this->game = $validated;
        $this->services = $validatedServices;
        ++$this->revision;
    }

    public function snapshot(): array
    {
        return ['version' => self::SNAPSHOT_VERSION, 'model' => $this->definition->identity->toArray(), 'setup' => $this->setup->toArray(),
            'revision' => $this->revision, 'random' => $this->services->random->snapshot(), 'state' => $this->game->snapshot()];
    }
}
