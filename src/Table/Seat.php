<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Table;

use DomainException;
use InvalidArgumentException;
use P5ych0\CardGames\Support\Validate;

final readonly class Seat
{
    public function __construct(
        public int $number,
        public string $playerId,
        public string $displayName,
        public string $controllerId,
        public string $participationId,
        public int $buyIn,
        public ?PlayReservation $reservation = null,
        public bool $ready = false,
        public ?string $consent = null,
        public ?int $disconnectedUntil = null,
        public bool $leaveAfter = false,
        public ?int $confirmationUntil = null,
    ) {
        HouseAccount::requirePersonal($playerId);
        Identifiers::require($controllerId);
        Identifiers::require($participationId);
        Validate::text($displayName);
        FundingAmount::wholeChips($buyIn);
        if ($number < 1 || $number > 1000 || ($ready && ($consent === null || $disconnectedUntil !== null))
            || ($disconnectedUntil !== null && $disconnectedUntil < 1)
            || ($confirmationUntil !== null && ($confirmationUntil < 1 || $reservation !== null || $ready))
        ) {
            throw new InvalidArgumentException('Invalid seat number, readiness or disconnect deadline.');
        }
        if ($reservation !== null && ($reservation->request->playerId !== $playerId
            || $reservation->request->seatId !== (string) $number || $reservation->request->participationId !== $participationId
            || $reservation->request->amount->units !== FundingAmount::wholeChips($buyIn)->units)
        ) {
            throw new InvalidArgumentException('The reservation does not belong to this seat and contribution.');
        }
    }

    public function requireController(TableActor $actor): void
    {
        if ($actor->playerId !== $this->playerId || $actor->controllerId !== $this->controllerId || $this->disconnectedUntil !== null) {
            throw new DomainException('This controller does not own the connected seat.');
        }
    }

    public function confirmation(bool $ready, ?string $consent): self
    {
        return new self($this->number, $this->playerId, $this->displayName, $this->controllerId, $this->participationId,
            $this->buyIn, $this->reservation, $ready, $consent, $this->disconnectedUntil, $this->leaveAfter, $this->confirmationUntil);
    }

    public function disconnectExpired(int $now): bool
    {
        return $this->disconnectedUntil !== null && $this->disconnectedUntil <= $now;
    }

    public function waitingExpiry(int $now): ?string
    {
        if (($this->confirmationUntil !== null && $this->confirmationUntil <= $now)
            || ($this->reservation !== null && $this->reservation->request->expiresAt <= $now)) {
            return 'expired';
        }

        return $this->disconnectExpired($now) ? 'disconnect_timeout' : null;
    }

    public function funding(int $buyIn, ?PlayReservation $reservation, ?int $confirmationUntil = null): self
    {
        return new self($this->number, $this->playerId, $this->displayName, $this->controllerId, $this->participationId,
            $buyIn, $reservation, false, null, $this->disconnectedUntil, $this->leaveAfter, $confirmationUntil);
    }

    public function connection(string $controllerId, ?int $deadline): self
    {
        return new self($this->number, $this->playerId, $this->displayName, $controllerId, $this->participationId,
            $this->buyIn, $this->reservation, false, null, $deadline, $this->leaveAfter, $this->confirmationUntil);
    }

    public function departing(): self
    {
        return new self($this->number, $this->playerId, $this->displayName, $this->controllerId, $this->participationId,
            $this->buyIn, $this->reservation, false, null, $this->disconnectedUntil, true, $this->confirmationUntil);
    }

    public function toArray(): array
    {
        return ['number' => $this->number, 'player_id' => $this->playerId, 'display_name' => $this->displayName,
            'controller_id' => $this->controllerId, 'participation_id' => $this->participationId, 'buy_in' => $this->buyIn,
            'reservation' => $this->reservation === null ? null : ['request' => $this->reservation->request->toArray(), 'match_id' => $this->reservation->matchId],
            'ready' => $this->ready, 'consent' => $this->consent, 'disconnected_until' => $this->disconnectedUntil, 'leave_after' => $this->leaveAfter,
            'confirmation_until' => $this->confirmationUntil];
    }
}
