<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Game;

use InvalidArgumentException;
use P5ych0\CardGames\Support\Validate;

final readonly class ModelIdentity
{
    public function __construct(
        public string $id,
        public string $ruleset,
        public string $rulesVersion,
        public int $stateVersion,
        public string $catalogVersion,
    ) {
        if (preg_match('/\A[a-z][a-z0-9_-]{0,31}\z/', $id) !== 1) {
            throw new InvalidArgumentException('Model IDs must be 1-32 lowercase ASCII letters, digits, - or _, starting with a letter.');
        }
        Validate::id($ruleset);
        Validate::text($rulesVersion);
        Validate::text($catalogVersion);
        if ($stateVersion < 1) {
            throw new InvalidArgumentException('A state schema version must be positive.');
        }
    }

    public function toArray(): array
    {
        return ['id' => $this->id, 'ruleset' => $this->ruleset, 'rules_version' => $this->rulesVersion,
            'state_version' => $this->stateVersion, 'catalog_version' => $this->catalogVersion];
    }

    public static function fromArray(array $value): self
    {
        Validate::keys($value, ['id', 'ruleset', 'rules_version', 'state_version', 'catalog_version']);
        foreach (['id', 'ruleset', 'rules_version', 'catalog_version'] as $field) {
            if (!is_string($value[$field])) {
                throw new InvalidArgumentException('Invalid model identity.');
            }
        }
        if (!is_int($value['state_version'])) {
            throw new InvalidArgumentException('Invalid model state version.');
        }

        return new self($value['id'], $value['ruleset'], $value['rules_version'], $value['state_version'], $value['catalog_version']);
    }
}
