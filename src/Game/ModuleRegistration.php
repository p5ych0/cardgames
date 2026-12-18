<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Game;

use Closure;
use InvalidArgumentException;
use LogicException;

/** Register an immutable module or a factory producing a fresh module per session. */
final readonly class ModuleRegistration
{
    public GameDefinition $definition;
    private GameModule|Closure $source;

    public function __construct(mixed $source)
    {
        if (!$source instanceof GameModule && !$source instanceof Closure) {
            throw new InvalidArgumentException('Register a GameModule or a module factory.');
        }
        $this->source = $source;
        $this->definition = $this->resolve()->definition();
    }

    public function create(): GameModule
    {
        $module = $this->resolve();
        if (serialize($module->definition()) !== serialize($this->definition)) {
            throw new LogicException('A module factory must return the registered definition.');
        }

        return $module;
    }

    private function resolve(): GameModule
    {
        $module = $this->source instanceof Closure ? ($this->source)() : $this->source;
        if (!$module instanceof GameModule) {
            throw new InvalidArgumentException('A module factory must return a GameModule.');
        }

        return $module;
    }
}
