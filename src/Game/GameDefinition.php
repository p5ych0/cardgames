<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Game;

use DomainException;
use InvalidArgumentException;
use P5ych0\CardGames\Input\InputSchema;
use P5ych0\CardGames\Support\Validate;

final readonly class GameDefinition
{
    /** @param array<string, string> $rules Human-readable model rules, not a rule interpreter.
     *  @param list<string> $requiredCapabilities Required adapter capabilities.
     */
    public function __construct(
        public ModelIdentity $identity,
        public string $title,
        public PlayerLimits $players,
        public InputSchema $options = new InputSchema(),
        public array $rules = [],
        public array $requiredCapabilities = [],
    ) {
        Validate::text($title);
        Validate::ids($requiredCapabilities);
        foreach ($rules as $label => $text) {
            if (!is_string($label) || !is_string($text)) {
                throw new InvalidArgumentException('Rule descriptions must have string labels and values.');
            }
            Validate::text($label);
            Validate::text($text);
        }
        if (array_intersect(array_keys($options->fields), ['game', 'players', 'as', 'revision']) !== []) {
            throw new InvalidArgumentException('Setup fields cannot shadow host command options.');
        }
    }

    public function requireCapabilities(array $available): void
    {
        if (array_diff($this->requiredCapabilities, $available) !== []) {
            throw new DomainException('This adapter does not support the capabilities required by the model.');
        }
    }
}
