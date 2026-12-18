<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Table;

use Closure;
use DomainException;
use OutOfBoundsException;
use P5ych0\CardGames\Storage\PrivateDocuments;

/** Local synchronous store. One private atomic document owns tables and sessions. */
final class FileTableStore implements TableStore, TableTransaction
{
    private readonly PrivateDocuments $documents;
    private readonly MemoryTransaction $unit;
    private readonly MemoryTableStore $working;

    public function __construct(string $directory, private readonly TableCodec $codec)
    {
        $this->documents = new PrivateDocuments($directory);
        $this->unit = new MemoryTransaction();
        $this->working = new MemoryTableStore($codec, $this->unit);
        try {
            $this->documents->load('tables');
        } catch (OutOfBoundsException) {
            try {
                $this->documents->create('tables', []);
            } catch (DomainException) {
                $this->documents->load('tables');
            }
        }
    }

    public function transaction(): self
    {
        return $this;
    }

    public function active(): bool
    {
        return $this->unit->active();
    }

    public function run(Closure $operation): mixed
    {
        $this->unit->requireOwner();
        if ($this->active()) {
            return $this->unit->run($operation);
        }
        $result = null;
        $this->documents->update('tables', function (array $checkpoint) use ($operation, &$result): array {
            $this->working->rollback($checkpoint);
            $result = $this->unit->run($operation);

            return $this->working->capture();
        });

        return $result;
    }

    public function ids(): array
    {
        $this->unit->requireOwner();

        return $this->active() ? $this->working->ids() : array_map('strval', array_keys($this->documents->load('tables')));
    }

    public function find(string $id): Table
    {
        $this->unit->requireOwner();
        if ($this->active()) {
            return $this->working->find($id);
        }

        return $this->codec->decode($this->documents->load('tables')[$id] ?? throw new OutOfBoundsException('Unknown table.'));
    }

    public function insert(Table $table): void
    {
        $this->run(function () use ($table): void {
            $this->working->insert($table);
        });
    }

    public function save(Table $table, int $expectedRevision): void
    {
        $this->run(function () use ($table, $expectedRevision): void {
            $this->working->save($table, $expectedRevision);
        });
    }
}
