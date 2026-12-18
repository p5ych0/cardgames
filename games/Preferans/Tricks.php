<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\Preferans;

use P5ych0\CardGames\Games\Common\Cards;

final class Tricks
{
    public static function legal(array $hand, array $played, string $forced, string $trump): array
    {
        $suit = $forced !== '' ? $forced : ($played === [] ? '' : Cards::suit($played[array_key_first($played)]));
        if ($suit === '') {
            return $hand;
        }
        $follow = array_filter($hand, static fn (string $card): bool => Cards::suit($card) === $suit);
        if ($follow !== []) {
            return $follow;
        }
        $trumps = array_filter($hand, static fn (string $card): bool => Cards::suit($card) === $trump);

        return $trumps !== [] ? $trumps : $hand;
    }

    public static function winner(array $cards, string $forced, string $trump): string
    {
        $winner = array_key_first($cards);
        if ($forced !== '') {
            foreach ($cards as $id => $card) {
                if (Cards::suit($card) === $forced) {
                    $winner = $id;
                    break;
                }
            }
        }
        foreach ($cards as $id => $card) {
            if (Cards::beats($card, $cards[$winner], $trump)) {
                $winner = $id;
            }
        }

        return $winner;
    }
}
