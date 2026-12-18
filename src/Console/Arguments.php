<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Console;

use InvalidArgumentException;
use P5ych0\CardGames\Game\Viewer;

final class Arguments
{
    public static function options(array $arguments): array
    {
        $options = [];
        foreach ($arguments as $argument) {
            if (!is_string($argument) || preg_match('/\A--([a-z][a-z0-9-]*)=(.*)\z/D', $argument, $match) !== 1
                || array_key_exists($match[1], $options)
            ) {
                throw new InvalidArgumentException('Options must be unique --name=value arguments.');
            }
            $options[$match[1]] = $match[2];
        }

        return $options;
    }

    public static function integer(string $value): int
    {
        $integer = filter_var($value, FILTER_VALIDATE_INT);
        if ($integer === false || $integer < 0) {
            throw new InvalidArgumentException('Expected a nonnegative integer.');
        }

        return $integer;
    }

    public static function viewer(array &$options, bool $actorRequired = false): Viewer
    {
        $id = $options['as'] ?? null;
        unset($options['as']);
        if ($actorRequired && $id === null) {
            throw new InvalidArgumentException('Select an acting participant with --as=PLAYER_ID.');
        }

        return new Viewer($id);
    }
}
