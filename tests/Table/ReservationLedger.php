<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Table;

use DomainException;
use P5ych0\CardGames\Table\MatchContext;
use P5ych0\CardGames\Table\MemoryParticipant;
use P5ych0\CardGames\Table\MemoryTransaction;
use P5ych0\CardGames\Table\PlayReservation;
use P5ych0\CardGames\Table\ReservationPort;
use P5ych0\CardGames\Table\ReservationRequest;
use P5ych0\CardGames\Table\SettlementPlan;

final class ReservationLedger implements ReservationPort, MemoryParticipant
{
    public array $available = [];
    public array $holds = [];
    public array $settlements = [];
    public array $calls = [];
    public ?string $fail = null;

    public function __construct(private readonly MemoryTransaction $unit, private readonly MutableClock $clock)
    {
        $unit->enlist($this);
    }

    public function transaction(): MemoryTransaction
    {
        return $this->unit;
    }

    public function reserve(ReservationRequest $request): PlayReservation
    {
        $this->unit->requireOwner();
        $this->calls[] = 'reserve';
        if (isset($this->holds[$request->id])) {
            throw new DomainException('Duplicate reserve.');
        }
        if (($this->available[$request->playerId] ?? 0) < $request->amount->units) {
            throw new DomainException('Insufficient available funds.');
        }
        $this->available[$request->playerId] -= $request->amount->units;
        $this->holds[$request->id] = ['request' => $request->toArray(), 'match' => null];
        $this->inject('reserve');

        return new PlayReservation($request);
    }

    public function activate(PlayReservation $reservation, MatchContext $match): PlayReservation
    {
        $this->calls[] = 'activate';
        $hold = $this->holds[$reservation->request->id] ?? throw new DomainException('Unknown hold.');
        if ($hold['request'] !== $reservation->request->toArray() || $hold['match'] !== null) {
            throw new DomainException('Wrong hold terms.');
        }
        $this->holds[$reservation->request->id]['match'] = $match->matchId;
        $this->inject('activate');

        return new PlayReservation($reservation->request, $match->matchId);
    }

    public function release(PlayReservation $reservation, string $reason): void
    {
        $this->calls[] = 'release:' . $reason;
        $hold = $this->holds[$reservation->request->id] ?? throw new DomainException('Unknown hold.');
        if ($reason === 'expired' && $hold['request']['expires_at'] > $this->clock->now()) {
            throw new DomainException('A live reservation cannot expire before its deadline.');
        }
        if ($hold['match'] !== null) {
            throw new DomainException('Active participation cannot be released.');
        }
        $this->available[$reservation->request->playerId] += $reservation->request->amount->units;
        unset($this->holds[$reservation->request->id]);
        $this->inject('release');
    }

    public function settle(SettlementPlan $plan): void
    {
        $this->calls[] = 'settle';
        if (isset($this->settlements[$plan->match->matchId])) {
            if ($this->settlements[$plan->match->matchId] !== $plan->fingerprint()) {
                throw new DomainException('Conflicting match result.');
            }

            return;
        }
        foreach ($plan->entries as $entry) {
            $hold = $this->holds[$entry->reservationId] ?? throw new DomainException('Unknown settlement reservation.');
            if ($hold['match'] !== $plan->match->matchId || $hold['request']['amount'] !== $entry->initial->toArray()) {
                throw new DomainException('Wrong settlement terms.');
            }
            $this->available[$entry->playerId] += $entry->returned->units;
            unset($this->holds[$entry->reservationId]);
            $this->inject('payout');
        }
        $this->settlements[$plan->match->matchId] = $plan->fingerprint();
    }

    private function inject(string $point): void
    {
        if ($this->fail === $point) {
            throw new DomainException('Injected failure after ' . $point);
        }
    }

    public function capture(): array
    {
        return [$this->available, $this->holds, $this->settlements, $this->calls];
    }

    public function rollback(array $checkpoint): void
    {
        [$this->available, $this->holds, $this->settlements, $this->calls] = $checkpoint;
    }
}
