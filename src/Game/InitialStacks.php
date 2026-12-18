<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Game;

use InvalidArgumentException;
use P5ych0\CardGames\Components\ChipLedger;
use P5ych0\CardGames\Support\Validate;
use P5ych0\CardGames\Support\ScalarData;

/** Trusted, immutable allocation of conserved chips, separate from model options. */
final readonly class InitialStacks
{
    public int $total;
    public array $amounts;

    public function __construct(array $amounts)
    {
        $this->amounts = ScalarData::copy($amounts);
        Validate::ids(array_keys($amounts));
        if ($amounts === []) {
            throw new InvalidArgumentException('Initial stacks require participants.');
        }
        $total = 0;
        foreach ($amounts as $amount) {
            if (!is_int($amount) || $amount < 1 || $amount > ChipLedger::MAX_SUPPLY - $total) {
                throw new InvalidArgumentException('Invalid initial stack or excessive chip supply.');
            }
            $total += $amount;
        }
        $this->total = $total;
    }

    public function requireRoster(array $ids): void
    {
        Validate::keys($this->amounts, $ids);
    }

    public function amount(string $id): int
    {
        return $this->amounts[$id] ?? throw new InvalidArgumentException('Missing initial stack.');
    }

    public function net(array $balances): array
    {
        Validate::keys($balances, array_keys($this->amounts));
        $net = [];
        foreach ($this->amounts as $id => $initial) {
            if (!is_int($balances[$id]) || $balances[$id] < 0 || $balances[$id] > $this->total) {
                throw new InvalidArgumentException('Invalid remaining stack.');
            }
            $net[$id] = $balances[$id] - $initial;
        }

        return $net;
    }
}
