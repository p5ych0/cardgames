<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Table;

use DomainException;

final readonly class PlayReservation
{
    public function __construct(public ReservationRequest $request, public ?string $matchId = null)
    {
        if ($matchId !== null) {
            Identifiers::require($matchId);
        }
    }

    public function requireRequest(ReservationRequest $expected, ?string $matchId): void
    {
        if ($this->request->toArray() !== $expected->toArray() || $this->matchId !== $matchId) {
            throw new DomainException('The funding adapter returned a reservation for different participation terms.');
        }
    }
}
