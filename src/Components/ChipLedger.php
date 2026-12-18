<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Components;

use DomainException;
use InvalidArgumentException;

/** Integer game units, with conserved supply. Betting and payout rules belong to the model. */
final class ChipLedger
{
    public const int MAX_SUPPLY = 1000000000;

    /** @param array<string, int> $balances Include escrow/pot accounts explicitly. */
    public function __construct(private array $balances)
    {
        if ($balances === []) {
            throw new InvalidArgumentException('A chip ledger needs accounts.');
        }
        foreach ($balances as $account => $amount) {
            if (!is_string($account) || !is_int($amount) || $amount < 0 || $amount > self::MAX_SUPPLY) {
                throw new InvalidArgumentException('Invalid chip account or balance.');
            }
            if (preg_match('/\A[a-zA-Z][a-zA-Z0-9_-]{0,127}\z/', $account) !== 1) {
                throw new InvalidArgumentException('Invalid chip account identifier.');
            }
        }
        if (array_sum($balances) > self::MAX_SUPPLY) {
            throw new InvalidArgumentException('Chip supply exceeds the supported limit.');
        }
    }

    public function balance(string $account): int
    {
        return $this->balances[$account] ?? throw new InvalidArgumentException('Unknown chip account.');
    }

    public function transfer(string $from, string $to, int $amount): void
    {
        $available = $this->balance($from);
        $this->balance($to);
        if ($from === $to || $amount < 0 || $amount > $available) {
            throw new DomainException('Transfer requires distinct accounts and sufficient chips.');
        }
        $this->balances[$from] -= $amount;
        $this->balances[$to] += $amount;
    }

    public function total(): int
    {
        return array_sum($this->balances);
    }

    public function snapshot(): array
    {
        return $this->balances;
    }
}
