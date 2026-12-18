<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Game;

use Closure;
use InvalidArgumentException;
use P5ych0\CardGames\Runtime\Clock;
use P5ych0\CardGames\Runtime\GameServices;
use P5ych0\CardGames\Runtime\RandomStream;
use P5ych0\CardGames\Runtime\SystemClock;
use P5ych0\CardGames\Support\Validate;

final class GameRegistry
{
    /** @var array<string, GameModule> */
    private array $modules = [];
    /** @var array<string, GameDefinition> */
    private array $definitions = [];

    /** @param list<GameModule> $modules
     *  @param (Closure(): RandomStream)|null $randomFactory
     */
    public function __construct(
        array $modules,
        private readonly Clock $clock = new SystemClock(),
        private readonly ?Closure $randomFactory = null,
    ) {
        foreach ($modules as $module) {
            if (!$module instanceof GameModule) {
                throw new InvalidArgumentException('Register GameModule objects only.');
            }
            $definition = $module->definition();
            $id = $definition->identity->id;
            if (isset($this->modules[$id])) {
                throw new InvalidArgumentException('Game IDs must be unique.');
            }
            $this->modules[$id] = $module;
            $this->definitions[$id] = $definition;
        }
    }

    /** @return array<string, GameDefinition> */
    public function available(): array
    {
        return $this->definitions;
    }

    public function definition(string $id): GameDefinition
    {
        return $this->definitions[$id] ?? throw new InvalidArgumentException('Unknown game. Run list to see registered models.');
    }

    public function singleId(): string
    {
        if (count($this->modules) !== 1) {
            throw new InvalidArgumentException('Choose a registered game with --game=ID. Run list to see the models.');
        }

        return array_key_first($this->modules);
    }

    public function start(string $id, ?GameSetup $setup = null): Session
    {
        $definition = $this->definition($id);
        $setup ??= GameSetup::numbered($definition->players->default);
        $setup = $this->validatedSetup($id, $setup, true);
        $random = $this->randomFactory === null ? RandomStream::secure() : ($this->randomFactory)();
        $services = new GameServices($random, $this->clock);
        $game = $this->modules[$id]->start($setup, $services);
        $validated = GameRestorer::restore($this->modules[$id], $setup, $game->snapshot(), $services);

        return new Session($this->modules[$id], $definition, $setup, $services, $validated);
    }

    public function restore(array $snapshot): Session
    {
        Validate::keys($snapshot, ['version', 'model', 'setup', 'revision', 'random', 'state']);
        if ($snapshot['version'] !== Session::SNAPSHOT_VERSION || !is_int($snapshot['revision']) || $snapshot['revision'] < 0
            || !is_array($snapshot['model']) || !is_array($snapshot['setup'])
            || !is_array($snapshot['random']) || !is_array($snapshot['state'])
        ) {
            throw new InvalidArgumentException('Invalid session checkpoint.');
        }
        $identity = ModelIdentity::fromArray($snapshot['model']);
        $definition = $this->definition($identity->id);
        if ($identity->toArray() !== $definition->identity->toArray()) {
            throw new InvalidArgumentException('The saved ruleset, catalog or state schema is incompatible with this model.');
        }
        $setup = $this->validatedSetup($identity->id, GameSetup::fromArray($snapshot['setup']), false);
        $services = new GameServices(RandomStream::restore($snapshot['random']), $this->clock);

        return new Session(
            $this->modules[$identity->id],
            $definition,
            $setup,
            $services,
            GameRestorer::restore($this->modules[$identity->id], $setup, $snapshot['state'], $services),
            $snapshot['revision']
        );
    }

    private function validatedSetup(string $id, GameSetup $setup, bool $defaults): GameSetup
    {
        $definition = $this->definition($id);
        $definition->players->requireCount(count($setup->players));
        $normalized = new GameSetup($setup->players, $definition->options->normalize($setup->options, $defaults));
        $this->modules[$id]->validateSetup($normalized);

        return $normalized;
    }
}
