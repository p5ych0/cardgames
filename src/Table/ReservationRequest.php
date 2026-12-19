<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Table;

use InvalidArgumentException;

final readonly class ReservationRequest
{
    public function __construct(
        public string $id,
        public string $playerId,
        public string $tableId,
        public string $participationId,
        public string $seatId,
        public FundingAmount $amount,
        public int $expiresAt,
    ) {
        HouseAccount::requireRole($playerId, $seatId === 'house');
        foreach ([$id, $tableId, $participationId, $seatId] as $value) {
            Identifiers::require($value);
        }
        if ($amount->units < 1 || $expiresAt < 1) {
            throw new InvalidArgumentException('A play reservation needs a positive amount and expiry.');
        }
    }

    public function toArray(): array
    {
        return ['id' => $this->id, 'player_id' => $this->playerId, 'table_id' => $this->tableId,
            'participation_id' => $this->participationId, 'seat_id' => $this->seatId,
            'amount' => $this->amount->toArray(), 'expires_at' => $this->expiresAt];
    }
}
