<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Table;

interface TableIds
{
    public function next(string $kind): string;
}
