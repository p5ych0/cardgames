<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Support;

use P5ych0\CardGames\Table\MemoryParticipant;

final class MemoryCounter implements MemoryParticipant
{
    public function __construct(private int $value = 0)
    {
    }

    public function increment(): void
    {
        ++$this->value;
    }

    public function capture(): array
    {
        return ['value' => $this->value];
    }

    public function rollback(array $state): void
    {
        $this->value = $state['value'];
    }
}
