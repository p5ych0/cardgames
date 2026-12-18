<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Table;

use InvalidArgumentException;

final readonly class SettlementEntry
{
    public function __construct(
        public string $playerId,
        public string $participationId,
        public string $seatId,
        public FundingAmount $initial,
        public FundingAmount $returned,
        public ?string $reservationId = null,
        public bool $house = false,
    ) {
        foreach ([$playerId, $participationId, $seatId] as $id) {
            Identifiers::require($id);
        }
        if ($reservationId !== null) {
            Identifiers::require($reservationId);
        }
        if ($initial->asset !== $returned->asset) {
            throw new InvalidArgumentException('A settlement entry cannot convert assets.');
        }
    }

    public function toArray(): array
    {
        return ['player_id' => $this->playerId, 'participation_id' => $this->participationId, 'seat_id' => $this->seatId,
            'initial' => $this->initial->toArray(), 'returned' => $this->returned->toArray(),
            'reservation_id' => $this->reservationId, 'house' => $this->house];
    }
}
