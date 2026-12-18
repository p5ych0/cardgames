<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Runtime;

use InvalidArgumentException;
use P5ych0\CardGames\Game\Game;
use P5ych0\CardGames\Game\GameDefinition;
use P5ych0\CardGames\Game\GameModule;
use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Game\SetupNormalizer;

/** Host-selected requirements are enforced again on every restoration. */
final readonly class RequiredOptionsModule implements GameModule, SetupNormalizer
{
    public function __construct(private GameModule $module, private array $required)
    {
        $fields = $module->definition()->options->fields;
        foreach ($required as $key => $value) {
            if (!isset($fields[$key])) {
                throw new InvalidArgumentException('The module cannot enforce a required dealing option: ' . $key);
            }
            $fields[$key]->validate($value);
        }
    }

    public function definition(): GameDefinition
    {
        return $this->module->definition();
    }

    public function validateSetup(GameSetup $setup): void
    {
        $this->module->validateSetup($setup);
        foreach ($this->required as $key => $value) {
            if (($setup->options[$key] ?? null) !== $value) {
                throw new InvalidArgumentException('Required dealing policy conflicts at options.' . $key);
            }
        }
    }

    public function normalizeSetup(GameSetup $setup, bool $defaults): GameSetup
    {
        return $this->module instanceof SetupNormalizer ? $this->module->normalizeSetup($setup, $defaults)
            : $setup->normalizeOptions($this->definition()->options, $defaults);
    }

    public function start(GameSetup $setup, GameServices $services): Game
    {
        $this->validateSetup($setup);

        return $this->module->start($setup, $services);
    }

    public function restore(GameSetup $setup, array $state, GameServices $services): Game
    {
        $this->validateSetup($setup);

        return $this->module->restore($setup, $state, $services);
    }
}
