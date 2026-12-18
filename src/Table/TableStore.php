<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Table;

interface TableStore
{
    public function transaction(): TableTransaction;

    public function ids(): array;

    public function find(string $id): Table;

    public function insert(Table $table): void;

    public function save(Table $table, int $expectedRevision): void;
}
