<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\Common;

use InvalidArgumentException;
use P5ych0\CardDeck\Cards\CardSet;
use P5ych0\CardDeck\Cards\StandardDeck;

final class Cards
{
    public static function pack(int $size, int $copies = 1): array
    {
        $cards = match ($size) {
            32 => StandardDeck::cards32(),
            36 => StandardDeck::cards36(),
            52 => StandardDeck::cards52(),
            default => throw new InvalidArgumentException('Unsupported standard pack.'),
        };

        return CardSet::repeat($cards, $copies);
    }

    public static function rank(string $code): int
    {
        return match (substr($code, 1)) {
            'A' => 14, 'K' => 13, 'Q' => 12, 'J' => 11, '+' => 10,
            default => (int) substr($code, 1),
        };
    }

    public static function suit(string $code): string
    {
        return substr($code, 0, 1);
    }

    public static function beats(string $card, string $other, string $trump): bool
    {
        return self::suit($card) === self::suit($other)
            ? self::rank($card) > self::rank($other)
            : self::suit($card) === $trump;
    }
}
