<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Runtime;

use Closure;
use InvalidArgumentException;
use P5ych0\CardGames\Game\GameModule;
use P5ych0\CardGames\Game\GameRegistry;

/** Factories and custom shufflers are trusted host configuration, never request data. */
final readonly class TableRegistryFactory
{
    /** @param array<string, Closure(ShuffleCatalog): GameModule> $factories */
    public function __construct(private array $factories, private array $requiredOptions, private array $customShufflers = [])
    {
        foreach ($factories as $id => $factory) {
            if (!is_string($id) || !$factory instanceof Closure) {
                throw new InvalidArgumentException('Table modules require trusted named factories.');
            }
        }
    }

    public function create(string $profile, array $allowed, bool $competitive, bool $profileReserved): GameRegistry
    {
        $factory = $this->factories[$profile] ?? throw new InvalidArgumentException('Unknown table profile.');
        $protected = $competitive || $profileReserved;
        if ($protected && ($allowed !== ['uniform'] || !array_key_exists($profile, $this->requiredOptions))) {
            throw new InvalidArgumentException('Protected tables require a registered secure uniform dealing policy.');
        }
        $catalog = new ShuffleCatalog($this->customShufflers, $allowed);
        $required = $protected ? $this->requiredOptions[$profile] : [];

        return new GameRegistry([static fn (): GameModule => new RequiredOptionsModule($factory($catalog), $required)]);
    }

    public function required(string $profile, bool $protected): array
    {
        return $protected ? ($this->requiredOptions[$profile] ?? throw new InvalidArgumentException('No secure policy for this profile.')) : [];
    }
}
