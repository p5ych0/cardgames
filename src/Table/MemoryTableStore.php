<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Table;

use DomainException;
use OutOfBoundsException;

final class MemoryTableStore implements TableStore, MemoryParticipant
{
    private array $tables = [];

    public function __construct(private readonly TableCodec $codec, private readonly MemoryTransaction $unit = new MemoryTransaction())
    {
        $unit->enlist($this);
    }

    public function transaction(): MemoryTransaction
    {
        return $this->unit;
    }

    public function ids(): array
    {
        $this->unit->requireOwner();

        return array_map('strval', array_keys($this->tables));
    }

    public function find(string $id): Table
    {
        $this->unit->requireOwner();

        return $this->codec->decode($this->tables[$id] ?? throw new OutOfBoundsException('Unknown table.'));
    }

    public function insert(Table $table): void
    {
        $this->unit->requireOwner();
        if (isset($this->tables[$table->id]) || $table->revision() !== 0) {
            throw new DomainException('The table already exists or has a nonzero initial revision.');
        }
        $snapshot = $table->toArray();
        $this->codec->decode($snapshot);
        $this->tables[$table->id] = $snapshot;
    }

    public function save(Table $table, int $expectedRevision): void
    {
        $this->unit->requireOwner();
        if (($this->tables[$table->id]['revision'] ?? null) !== $expectedRevision || $table->revision() !== $expectedRevision + 1) {
            throw new DomainException('The saved table revision changed.');
        }
        $snapshot = $table->toArray();
        $this->codec->decode($snapshot);
        $this->tables[$table->id] = $snapshot;
    }

    public function capture(): array
    {
        $this->unit->requireOwner();

        return $this->tables;
    }

    public function rollback(array $checkpoint): void
    {
        $this->unit->requireOwner();
        $this->tables = $checkpoint;
    }
}
