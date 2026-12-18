<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Table;

use P5ych0\CardGames\Support\Validate;

final readonly class SecureTableIds implements TableIds
{
    public function next(string $kind): string
    {
        Validate::id($kind);

        return $kind . '-' . bin2hex(random_bytes(16));
    }
}
