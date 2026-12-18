<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Support;

use InvalidArgumentException;

final class Validate
{
    public static function id(string $value): void
    {
        if (preg_match('/\A[a-zA-Z][a-zA-Z0-9_-]{0,63}\z/', $value) !== 1) {
            throw new InvalidArgumentException('An identifier must start with a letter and contain only letters, digits, - or _.');
        }
    }

    public static function text(string $value): void
    {
        if (trim($value) === '' || !mb_check_encoding($value, 'UTF-8') || preg_match('/[\x00-\x1f\x7f]/', $value) === 1) {
            throw new InvalidArgumentException('A nonempty, single-line UTF-8 value is required.');
        }
    }

    public static function keys(array $value, array $expected): void
    {
        $actual = array_keys($value);
        sort($actual);
        sort($expected);
        if ($actual !== $expected) {
            throw new InvalidArgumentException('Unexpected or missing checkpoint fields.');
        }
    }

    public static function ids(array $values): void
    {
        if (!array_is_list($values) || count(array_unique($values, SORT_REGULAR)) !== count($values)) {
            throw new InvalidArgumentException('Expected a list of unique identifiers.');
        }
        foreach ($values as $value) {
            if (!is_string($value)) {
                throw new InvalidArgumentException('Identifiers must be strings.');
            }
            self::id($value);
        }
    }
}
