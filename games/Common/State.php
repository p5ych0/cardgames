<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\Common;

use InvalidArgumentException;
use P5ych0\CardGames\Support\Validate;

final class State
{
    public static function require(bool $condition): void
    {
        if (!$condition) {
            throw new InvalidArgumentException('Invalid game checkpoint.');
        }
    }

    /** Check exact keys and primitive types before reading model state. */
    public static function shape(array $state, array $template): void
    {
        Validate::keys($state, array_keys($template));
        foreach ($template as $key => $example) {
            self::require(gettype($state[$key]) === gettype($example));
        }
    }

    public static function integer(mixed $value, int $minimum, int $maximum): void
    {
        self::require(is_int($value) && $value >= $minimum && $value <= $maximum);
    }

    public static function integers(array $values, array $keys, int $minimum, int $maximum): void
    {
        Validate::keys($values, $keys);
        foreach ($values as $value) {
            self::integer($value, $minimum, $maximum);
        }
    }

    public static function subset(array $values, array $allowed): void
    {
        self::require(array_is_list($values) && count(array_unique($values, SORT_REGULAR)) === count($values));
        foreach ($values as $value) {
            self::require(in_array($value, $allowed, true));
        }
    }
}
