<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Game;

use InvalidArgumentException;

final readonly class PlayerLimits
{
    /** @param list<int>|null $allowed */
    public function __construct(public int $minimum, public int $maximum, public int $default, public ?array $allowed = null)
    {
        if ($minimum < 1 || $maximum < $minimum || ($allowed !== null && (!array_is_list($allowed) || $allowed === []))) {
            throw new InvalidArgumentException('Invalid player limits.');
        }
        foreach ($allowed ?? [] as $count) {
            if (!is_int($count) || $count < $minimum || $count > $maximum) {
                throw new InvalidArgumentException('Allowed player counts must lie within the limits.');
            }
        }
        if ($allowed !== null && count(array_unique($allowed)) !== count($allowed)) {
            throw new InvalidArgumentException('Allowed player counts must be unique.');
        }
        $this->requireCount($default);
    }

    public function requireCount(int $count): void
    {
        if ($count < $this->minimum || $count > $this->maximum
            || ($this->allowed !== null && !in_array($count, $this->allowed, true))
        ) {
            throw new InvalidArgumentException('This player count is not supported by the selected model.');
        }
    }
}
