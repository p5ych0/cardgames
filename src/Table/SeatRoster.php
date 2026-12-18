<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Table;

use DomainException;
use InvalidArgumentException;

final class SeatRoster
{
    private array $seats = [];

    /** @param list<Seat> $seats */
    public function __construct(array $seats = [])
    {
        foreach ($seats as $seat) {
            if (!$seat instanceof Seat) {
                throw new InvalidArgumentException('Expected a seat value.');
            }
            $this->add($seat);
        }
    }

    public function all(): array
    {
        return array_values($this->seats);
    }

    public function count(): int
    {
        return count($this->seats);
    }

    public function player(?string $id): ?Seat
    {
        foreach ($this->seats as $seat) {
            if ($seat->playerId === $id) {
                return $seat;
            }
        }

        return null;
    }

    public function add(Seat $seat): void
    {
        if (isset($this->seats[$seat->number]) || $this->player($seat->playerId) !== null) {
            throw new DomainException('The seat or player already belongs to this roster.');
        }
        $this->seats[$seat->number] = $seat;
        ksort($this->seats);
    }

    public function replace(Seat $seat): void
    {
        $current = $this->seats[$seat->number] ?? throw new DomainException('Unknown seat.');
        if ($current->participationId !== $seat->participationId || $current->playerId !== $seat->playerId) {
            throw new DomainException('Replacing a seat cannot change its participant.');
        }
        $this->seats[$seat->number] = $seat;
    }

    public function remove(Seat $seat): void
    {
        if (($this->seats[$seat->number] ?? null)?->participationId !== $seat->participationId) {
            throw new DomainException('Unknown participation.');
        }
        unset($this->seats[$seat->number]);
    }

    public function clearReady(): void
    {
        foreach ($this->seats as $number => $seat) {
            $this->seats[$number] = $seat->confirmation(false, null);
        }
    }
}
