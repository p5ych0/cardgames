<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Table;

use InvalidArgumentException;
use OverflowException;

/** CHIP amounts use half-chip units at the funding boundary. */
final readonly class FundingAmount
{
    public function __construct(public string $asset, public int $units)
    {
        if ($asset !== 'CHIP' || $units < 0) {
            throw new InvalidArgumentException('Funding requires nonnegative exact CHIP units.');
        }
    }

    public static function wholeChips(int $chips): self
    {
        if ($chips < 0 || $chips > intdiv(PHP_INT_MAX, 2)) {
            throw new OverflowException('Whole-chip amount is outside the exact integer range.');
        }

        return new self('CHIP', 2 * $chips);
    }

    public function plus(self $other): self
    {
        if ($other->asset !== $this->asset || $other->units > PHP_INT_MAX - $this->units) {
            throw new OverflowException('Funding totals must have one asset and fit an integer.');
        }

        return new self($this->asset, $this->units + $other->units);
    }

    public function toArray(): array
    {
        return ['asset' => $this->asset, 'units' => $this->units];
    }
}
