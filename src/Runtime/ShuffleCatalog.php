<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Runtime;

use Closure;
use InvalidArgumentException;
use P5ych0\CardDeck\Shufflers\Hindu;
use P5ych0\CardDeck\Shufflers\Overhand;
use P5ych0\CardDeck\Shufflers\Riffle;
use P5ych0\CardDeck\Shufflers\ShuffleStrategy;
use P5ych0\CardGames\Support\Validate;
use Random\Randomizer;

final readonly class ShuffleCatalog
{
    private const array STANDARD = [
        'uniform' => 'Uniform shuffle',
        'riffle' => 'Riffle shuffle (seven passes)',
        'overhand' => 'Overhand shuffle (seven passes)',
        'hindu' => 'Hindu shuffle (seven passes)',
    ];

    /** @param array<string, array{label: string, factory: Closure(int, RandomStream): ShuffleStrategy}> $custom */
    public function __construct(private array $custom = [])
    {
        foreach ($custom as $id => $definition) {
            if (!is_string($id) || isset(self::STANDARD[$id]) || !is_array($definition)) {
                throw new InvalidArgumentException('Custom shufflers require unique nonstandard identifiers.');
            }
            Validate::id($id);
            Validate::keys($definition, ['label', 'factory']);
            if (!is_string($definition['label']) || !$definition['factory'] instanceof Closure) {
                throw new InvalidArgumentException('A shuffler needs a label and a trusted factory.');
            }
            Validate::text($definition['label']);
        }
    }

    public function choices(): array
    {
        return [...self::STANDARD, ...array_map(static fn (array $option): string => $option['label'], $this->custom)];
    }

    public function require(string $id): void
    {
        if (!array_key_exists($id, $this->choices())) {
            throw new InvalidArgumentException('The selected shuffler is not registered.');
        }
    }

    public function create(string $id, int $hand, RandomStream $random): ShuffleStrategy
    {
        $this->require($id);
        if ($hand < 1) {
            throw new InvalidArgumentException('A shuffle requires a positive hand number.');
        }
        if (isset($this->custom[$id])) {
            return ($this->custom[$id]['factory'])($hand, $random);
        }
        $randomizer = new Randomizer(new StreamEngine($random));

        return match ($id) {
            'riffle' => new Riffle($randomizer, 7),
            'overhand' => new Overhand($randomizer, 7),
            'hindu' => new Hindu($randomizer, 7),
            default => new StreamShuffle($random),
        };
    }
}
