<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Table;

/** Enumerates a single committed snapshot outside a write transaction. */
interface TableScan
{
    /** @return iterable<Table> */
    public function tables(): iterable;
}
