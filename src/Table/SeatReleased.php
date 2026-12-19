<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Table;

/** The caller's seat was removed and no right to view the private table remains. */
final readonly class SeatReleased
{
    public function __construct(public string $id, public int $revision)
    {
    }

    public function toArray(): array
    {
        return ['id' => $this->id, 'revision' => $this->revision, 'seat_released' => true];
    }
}
