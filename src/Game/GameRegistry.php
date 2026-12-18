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
    /** @var array<string, ModuleRegistration> */
    private array $modules = [];
    /** @var array<string, GameDefinition> */
    private array $definitions = [];

    /** @param list<GameModule|Closure(): GameModule> $modules
     *  @param (Closure(): RandomStream)|null $randomFactory
     */
    public function __construct(
        array $modules,
        private readonly Clock $clock = new SystemClock(),
        private readonly ?Closure $randomFactory = null,
    ) {
        foreach ($modules as $module) {
            $registration = new ModuleRegistration($module);
            $id = $registration->definition->identity->id;
            if (isset($this->modules[$id])) {
                throw new InvalidArgumentException('Game IDs must be unique.');
            }
            $this->modules[$id] = $registration;
            $this->definitions[$id] = $registration->definition;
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

    /** Normalize and validate a proposed roster without starting a game or consuming randomness. */
    public function validateSetup(string $id, GameSetup $setup): GameSetup
    {
        $this->definition($id);

        return $this->validatedSetup($this->modules[$id]->create(), $setup, true);
    }

    public function start(string $id, ?GameSetup $setup = null): Session
    {
        $definition = $this->definition($id);
        $setup ??= GameSetup::numbered($definition->players->default);
        $module = $this->modules[$id]->create();
        $setup = $this->validatedSetup($module, $setup, true);
        $random = $this->randomFactory === null ? RandomStream::secure() : ($this->randomFactory)();
        $services = new GameServices(RandomStream::restore($random->snapshot()), $this->clock);
        $game = $module->start($setup, $services);
        $validated = GameRestorer::restore($module, $setup, $game->snapshot(), $services);

        return new Session($module, $definition, $setup, $services, $validated);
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
        $module = $this->modules[$identity->id]->create();
        $setup = $this->validatedSetup($module, GameSetup::fromArray($snapshot['setup']), false);
        $services = new GameServices(RandomStream::restore($snapshot['random']), $this->clock);

        return new Session(
            $module,
            $definition,
            $setup,
            $services,
            GameRestorer::restore($module, $setup, $snapshot['state'], $services),
            $snapshot['revision']
        );
    }

    private function validatedSetup(GameModule $module, GameSetup $setup, bool $defaults): GameSetup
    {
        $definition = $this->definition($module->definition()->identity->id);
        $definition->players->requireCount(count($setup->players));
        $normalized = $module instanceof SetupNormalizer ? $module->normalizeSetup($setup, $defaults)
            : $setup->normalizeOptions($definition->options, $defaults);
        $module->validateSetup($normalized);

        return $normalized;
    }
}
