<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Table;

final readonly class TableFilter
{
    public function __construct(public ?string $profile = null, public ?TableStatus $status = null, public bool $freeSeats = false)
    {
    }

    public function accepts(Table $table): bool
    {
        return ($this->profile === null || $table->config()->profile === $this->profile)
            && ($this->status === null || $table->status() === $this->status)
            && (!$this->freeSeats || ($table->status() === TableStatus::Waiting && !$table->draining()
                && count($table->seats()) < $table->config()->capacity()));
    }
}
