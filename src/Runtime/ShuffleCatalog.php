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
    private array $allowed;
    private const array STANDARD = [
        'uniform' => 'Uniform shuffle',
        'riffle' => 'Riffle shuffle (seven passes)',
        'overhand' => 'Overhand shuffle (seven passes)',
        'hindu' => 'Hindu shuffle (35 passes, packets 1-12)',
    ];

    /** @param array<string, array{label: string, factory: Closure(int, RandomStream): ShuffleStrategy}> $custom */
    public function __construct(private array $custom = [], ?array $allowed = null)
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
        $registered = [...array_keys(self::STANDARD), ...array_keys($custom)];
        $allowed ??= $registered;
        Validate::ids($allowed);
        if ($allowed === [] || array_diff($allowed, $registered) !== []) {
            throw new InvalidArgumentException('A table needs a nonempty list of registered allowed shufflers.');
        }
        $this->allowed = $allowed;
    }

    public function choices(): array
    {
        $registered = [...self::STANDARD, ...array_map(static fn (array $option): string => $option['label'], $this->custom)];

        return array_intersect_key($registered, array_flip($this->allowed));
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
            'hindu' => new Hindu($randomizer, passes: 35, minPacketSize: 1, maxPacketSize: 12),
            default => new StreamShuffle($random),
        };
    }
}
