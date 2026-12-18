<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Table;

use InvalidArgumentException;

final class Identifiers
{
    public static function require(string $value): void
    {
        if ($value === '' || strlen($value) > 128 || trim($value) !== $value
            || !mb_check_encoding($value, 'UTF-8') || preg_match('/[\x00-\x1f\x7f]/', $value) === 1
        ) {
            throw new InvalidArgumentException('An external identifier must be 1-128 bytes of printable UTF-8.');
        }
    }
}
