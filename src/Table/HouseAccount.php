<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Table;

use InvalidArgumentException;

/** Host-provisioned funding identity. Never accept an account choice from a participant. */
final class HouseAccount
{
    public static function forOwner(string $owner): string
    {
        self::requirePersonal($owner);

        return 'house:' . hash('sha256', $owner);
    }

    public static function requirePersonal(string $id): void
    {
        self::requireRole($id, false);
    }

    public static function requireRole(string $id, bool $house): void
    {
        Identifiers::require($id);
        $isHouse = preg_match('/^house:[0-9a-f]{64}$/D', $id) === 1;
        if ($house !== $isHouse) {
            throw new InvalidArgumentException('The funding identity does not match its house or participant role.');
        }
    }
}
