<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Table;

use DomainException;
use InvalidArgumentException;
use OverflowException;

final class Table
{
    private SeatRoster $roster;

    public function __construct(
        public readonly string $id,
        public readonly string $ownerId,
        private TableConfig $config,
        private int $revision = 0,
        private TableStatus $status = TableStatus::Waiting,
        array $seats = [],
        private ?TableMatch $match = null,
        private array $invitations = [],
        private bool $draining = false,
        private ?SettlementPlan $settlement = null,
        private array $history = [],
    ) {
        Identifiers::require($id);
        HouseAccount::requirePersonal($ownerId);
        $this->roster = new SeatRoster($seats);
        if ($revision < 0 || ($match !== null && ($match->context->tableId !== $id || $match->config->toArray() !== $config->toArray()))
            || (in_array($status, [TableStatus::Running, TableStatus::Paused, TableStatus::Settling], true) !== ($match !== null))
            || (($status === TableStatus::Settling) !== ($settlement !== null))
        ) {
            throw new InvalidArgumentException('Invalid table lifecycle checkpoint.');
        }
        foreach ($seats as $seat) {
            if ($seat->number > $config->capacity() || ($seat->reservation !== null && $seat->reservation->request->tableId !== $id)) {
                throw new InvalidArgumentException('Seat exceeds table capacity or uses another table reservation.');
            }
        }
    }

    public function revision(): int
    {
        return $this->revision;
    }

    public function config(): TableConfig
    {
        return $this->config;
    }

    public function status(): TableStatus
    {
        return $this->status;
    }

    public function seats(): array
    {
        return $this->roster->all();
    }

    public function seat(?string $playerId): ?Seat
    {
        return $this->roster->player($playerId);
    }

    public function match(): ?TableMatch
    {
        return $this->match;
    }

    public function settlement(): ?SettlementPlan
    {
        return $this->settlement;
    }

    public function expiryDue(int $now): bool
    {
        foreach ($this->seats() as $seat) {
            if ($this->status === TableStatus::Waiting && $seat->waitingExpiry($now) !== null) {
                return true;
            }
            if ($this->status === TableStatus::Running && $seat->disconnectExpired($now)
                && !$this->match->timeoutProcessed($seat->playerId, $seat->disconnectedUntil)) {
                return true;
            }
        }

        return false;
    }

    public function history(): array
    {
        return $this->history;
    }

    public function draining(): bool
    {
        return $this->draining;
    }

    public function invitations(): array
    {
        return array_values($this->invitations);
    }

    public function invite(TableInvitation $invitation): void
    {
        $this->requireWaiting();
        $this->invitations[$invitation->id] = $invitation;
    }

    public function revoke(string $invitationId): void
    {
        unset($this->invitations[$invitationId]);
    }

    public function requireWaiting(): void
    {
        if ($this->status !== TableStatus::Waiting || $this->draining) {
            throw new DomainException('The table is not accepting waiting-room changes.');
        }
    }

    public function add(Seat $seat): void
    {
        $this->requireWaiting();
        if ($seat->number > $this->config->capacity()) {
            throw new DomainException('The requested seat exceeds table capacity.');
        }
        $this->roster->add($seat);
        $this->roster->clearReady();
    }

    public function remove(Seat $seat): void
    {
        $this->requireWaiting();
        $this->roster->remove($seat);
        $this->roster->clearReady();
    }

    public function replace(Seat $seat): void
    {
        $this->roster->replace($seat);
    }

    public function configure(TableConfig $config): void
    {
        $this->requireWaiting();
        foreach ($this->seats() as $seat) {
            if ($seat->number > $config->capacity() || $seat->reservation !== null) {
                throw new DomainException('Release existing holds and fit occupied seats before changing terms.');
            }
        }
        $this->config = $config;
        $this->roster->clearReady();
    }

    public function begin(TableMatch $match): void
    {
        $this->requireWaiting();
        $this->match = $match;
        $this->status = TableStatus::Running;
    }

    public function pause(): void
    {
        if ($this->status !== TableStatus::Running) {
            throw new DomainException('Only a running match can pause.');
        }
        $this->status = TableStatus::Paused;
    }

    public function resume(): void
    {
        if ($this->status !== TableStatus::Paused) {
            throw new DomainException('Only a paused match can resume.');
        }
        $this->status = TableStatus::Running;
    }

    public function finish(SettlementPlan $plan): void
    {
        if ($this->match?->context !== $plan->match || $this->settlement !== null) {
            throw new DomainException('Unexpected or repeated match completion.');
        }
        $this->settlement = $plan;
        $this->status = TableStatus::Settling;
    }

    public function settled(): void
    {
        if ($this->status !== TableStatus::Settling || $this->settlement === null) {
            throw new DomainException('There is no pending settlement.');
        }
        $this->history[] = $this->settlement;
        $this->settlement = null;
        $this->match = null;
        $this->roster = new SeatRoster();
        $this->status = $this->draining ? TableStatus::Closed : TableStatus::Waiting;
    }

    public function close(): void
    {
        $this->draining = true;
        if ($this->match === null) {
            if ($this->seats() !== []) {
                throw new DomainException('Release waiting seats before closing.');
            }
            $this->status = TableStatus::Closed;
        }
    }

    public function advance(int $expected): void
    {
        if ($expected !== $this->revision) {
            throw new DomainException('The table changed. Read its current revision.');
        }
        if ($this->revision === PHP_INT_MAX) {
            throw new OverflowException('Table revision exhausted.');
        }
        ++$this->revision;
    }

    /** Private persistence only. */
    public function toArray(): array
    {
        return ['id' => $this->id, 'owner_id' => $this->ownerId, 'config' => $this->config->toArray(), 'revision' => $this->revision,
            'status' => $this->status->value, 'seats' => array_map(static fn (Seat $seat): array => $seat->toArray(), $this->seats()),
            'match' => $this->match?->toArray(), 'invitations' => array_map(static fn (TableInvitation $invite): array => $invite->toArray(), $this->invitations()),
            'draining' => $this->draining, 'settlement' => $this->settlement?->toArray(),
            'history' => array_map(static fn (SettlementPlan $plan): array => $plan->toArray(), $this->history)];
    }
}
