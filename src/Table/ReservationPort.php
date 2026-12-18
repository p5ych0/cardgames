<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Table;

/** Funding changes join the table transaction; this port performs no provider I/O. */
interface ReservationPort
{
    public function transaction(): TableTransaction;

    public function reserve(ReservationRequest $request): PlayReservation;

    public function activate(PlayReservation $reservation, MatchContext $match): PlayReservation;

    public function release(PlayReservation $reservation, string $reason): void;

    public function settle(SettlementPlan $plan): void;
}
