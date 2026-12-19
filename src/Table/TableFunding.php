<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Table;

use DomainException;
use P5ych0\CardGames\Runtime\Clock;

final readonly class TableFunding
{
    public function __construct(private TableTransaction $transaction, private Clock $clock, private TableIds $ids, private ?ReservationPort $port)
    {
        if ($port !== null && $port->transaction() !== $transaction) {
            throw new DomainException('Table and funding writes must share exactly one transaction owner.');
        }
    }

    public function requireAdapter(TableConfig $config): void
    {
        if ($config->funding->mode === TableMode::ProfileReserved && $this->port === null) {
            throw new DomainException('Profile-reserved tables require a funding adapter.');
        }
    }

    public function hold(Table $table, Seat $seat): Seat
    {
        $terms = $table->config()->funding;
        $amount = $terms->choose($seat->buyIn);
        $reserve = $this->reserve($table, $seat->playerId, $seat->participationId, (string) $seat->number, $amount);

        return $seat->funding($amount, $reserve);
    }

    private function reserve(Table $table, string $playerId, string $participationId, string $seatId, int $chips): ?PlayReservation
    {
        if ($table->config()->funding->mode !== TableMode::ProfileReserved) {
            return null;
        }
        $this->requireAdapter($table->config());
        $request = new ReservationRequest($this->ids->next('reserve'), $playerId, $table->id, $participationId, $seatId,
            FundingAmount::wholeChips($chips), $this->clock->now() + $table->config()->reservationSeconds);
        $reservation = $this->port->reserve($request);
        $reservation->requireRequest($request, null);

        return $reservation;
    }

    public function activate(Seat $seat, MatchContext $match, TableConfig $config): Seat
    {
        $config->funding->choose($seat->buyIn);
        if (!$seat->ready || $seat->consent !== $config->fingerprint()) {
            throw new DomainException('Every seat must consent to the current contribution and table terms.');
        }
        if ($config->funding->mode !== TableMode::ProfileReserved) {
            return $seat;
        }
        $reserve = $seat->reservation ?? throw new DomainException('Missing play reservation.');
        if ($reserve->request->expiresAt <= $this->clock->now() || $reserve->matchId !== null) {
            throw new DomainException('The waiting reservation expired or is already active.');
        }
        $active = $this->activateReservation($reserve, $match);

        return $seat->funding($seat->buyIn, $active)->confirmation(true, $config->fingerprint());
    }

    private function activateReservation(PlayReservation $reserve, MatchContext $match): PlayReservation
    {
        $active = $this->port->activate($reserve, $match);
        $active->requireRequest($reserve->request, $match->matchId);

        return $active;
    }

    public function house(Table $table, MatchContext $match): ?PlayReservation
    {
        if ($table->config()->profile !== 'blackjack' || $table->config()->funding->mode !== TableMode::ProfileReserved) {
            return null;
        }
        $reserve = $this->reserve($table, HouseAccount::forOwner($table->ownerId), $this->ids->next('house'), 'house', $table->config()->options['bank']);

        return $this->activateReservation($reserve, $match);
    }

    public function release(Seat $seat, string $reason): void
    {
        if ($seat->reservation !== null) {
            $this->port->release($seat->reservation, $reason);
        }
    }

    public function settle(SettlementPlan $plan): void
    {
        if ($plan->mode === TableMode::ProfileReserved) {
            $this->port->settle($plan);
        }
    }
}
