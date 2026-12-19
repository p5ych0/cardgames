<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Table;

use Closure;
use DomainException;
use InvalidArgumentException;
use OutOfBoundsException;
use P5ych0\CardGames\Storage\PrivateDocuments;

/** Local synchronous store. One private atomic document owns tables and sessions. */
final class FileTableStore implements TableStore, TableTransaction, TableScan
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
            $this->read();
        } catch (OutOfBoundsException) {
            try {
                $this->documents->create('tables', ['tables' => []]);
            } catch (DomainException) {
                $this->read();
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
            $this->working->rollback($this->catalogue($checkpoint));
            $result = $this->unit->run($operation);

            return ['tables' => $this->working->capture()];
        });

        return $result;
    }

    public function ids(): array
    {
        $this->unit->requireOwner();

        return $this->active() ? $this->working->ids() : array_map('strval', array_keys($this->read()));
    }

    public function tables(): iterable
    {
        $this->requireCommittedScan();

        return $this->committedTables();
    }

    private function committedTables(): iterable
    {
        $this->requireCommittedScan();
        foreach ($this->read() as $snapshot) {
            yield $this->codec->decode($snapshot);
        }
    }

    private function requireCommittedScan(): void
    {
        if ($this->active()) {
            throw new DomainException('A catalogue iterator cannot expose an open file transaction.');
        }
    }

    public function find(string $id): Table
    {
        $this->unit->requireOwner();
        if ($this->active()) {
            return $this->working->find($id);
        }

        return $this->codec->decode($this->read()[$id] ?? throw new OutOfBoundsException('Unknown table.'));
    }

    private function read(): array
    {
        return $this->catalogue($this->documents->load('tables'));
    }

    private function catalogue(array $document): array
    {
        if (array_keys($document) !== ['tables'] || !is_array($document['tables'])) {
            throw new InvalidArgumentException('Expected a table catalogue.');
        }
        foreach ($document['tables'] as $id => $snapshot) {
            if (!is_array($snapshot) || ($snapshot['id'] ?? null) !== (string) $id) {
                throw new InvalidArgumentException('The table key and snapshot identity must agree.');
            }
        }

        return $document['tables'];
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
