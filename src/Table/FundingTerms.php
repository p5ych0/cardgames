<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Table;

use InvalidArgumentException;

final readonly class FundingTerms
{
    public int $maximumBuyIn;

    public function __construct(public TableMode $mode, public int $buyIn = 0, public string $stackPolicy = 'fixed_stack', ?int $maximumBuyIn = null)
    {
        $this->maximumBuyIn = $maximumBuyIn ?? $buyIn;
        if (!in_array($stackPolicy, ['fixed_stack', 'individual_buy_in'], true)) {
            throw new InvalidArgumentException('Unsupported stack policy; continuous_table is unavailable.');
        }
        if ($this->maximumBuyIn < $buyIn || ($stackPolicy === 'fixed_stack' && $this->maximumBuyIn !== $buyIn)
            || ($mode === TableMode::ScoreOnly && $stackPolicy !== 'fixed_stack')) {
            throw new InvalidArgumentException('Invalid buy-in interval or accounting mode.');
        }
        if (($mode === TableMode::ScoreOnly && $buyIn !== 0) || ($mode !== TableMode::ScoreOnly && $buyIn < 1)) {
            throw new InvalidArgumentException('Score-only tables have no buy-in; chip tables need a positive buy-in.');
        }
        FundingAmount::wholeChips($buyIn);
        FundingAmount::wholeChips($this->maximumBuyIn);
    }

    public function choose(?int $amount): int
    {
        if ($amount === null && $this->stackPolicy === 'fixed_stack') {
            return $this->buyIn;
        }
        if ($amount === null || !$this->accepts($amount)) {
            throw new InvalidArgumentException('Choose a buy-in within the table interval.');
        }

        return $amount;
    }

    public function accepts(int $amount): bool
    {
        return $amount >= $this->buyIn && $amount <= $this->maximumBuyIn;
    }

    public function toArray(): array
    {
        return ['mode' => $this->mode->value, 'buy_in' => $this->buyIn, 'stack_policy' => $this->stackPolicy,
            'maximum_buy_in' => $this->maximumBuyIn];
    }
}
