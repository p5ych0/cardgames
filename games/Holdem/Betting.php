<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\Holdem;

use DomainException;
use P5ych0\CardGames\Components\ChipLedger;
use P5ych0\CardGames\Games\Common\Seats;

/** No-limit decisions use raise-to totals, never an ambiguous additional amount. */
final class Betting
{
    public static function initial(array $seats, int $bigBlind, bool $preflop): array
    {
        return ['street' => array_fill_keys($seats, 0), 'acted_at' => array_fill_keys($seats, -1),
            'to_call' => $preflop ? $bigBlind : 0, 'last_raise' => $bigBlind];
    }

    public static function canRaise(array $round, string $actor): bool
    {
        return $round['acted_at'][$actor] <= 0 || $round['to_call'] - $round['acted_at'][$actor] >= $round['last_raise'];
    }

    public static function minimum(array $round): int
    {
        return $round['to_call'] + $round['last_raise'];
    }

    public static function commit(array &$round, array &$contributions, ChipLedger $chips, string $actor, int $amount): void
    {
        $chips->transfer(Seats::wallet($actor), 'pot', $amount);
        $round['street'][$actor] += $amount;
        $contributions[$actor] += $amount;
    }

    public static function call(array &$round, array &$contributions, ChipLedger $chips, string $actor): void
    {
        $amount = min($chips->balance(Seats::wallet($actor)), max(0, $round['to_call'] - $round['street'][$actor]));
        self::commit($round, $contributions, $chips, $actor, $amount);
        $round['acted_at'][$actor] = $round['to_call'];
    }

    public static function raise(array &$round, array &$contributions, ChipLedger $chips, string $actor, int $total): void
    {
        $maximum = $round['street'][$actor] + $chips->balance(Seats::wallet($actor));
        if (!self::canRaise($round, $actor) || $total <= $round['to_call'] || $total > $maximum
            || ($total < self::minimum($round) && $total !== $maximum)
        ) {
            throw new DomainException('Raise must reopen betting, cover the minimum, or be a legal short all-in.');
        }
        $increase = $total - $round['to_call'];
        self::commit($round, $contributions, $chips, $actor, $total - $round['street'][$actor]);
        if ($increase >= $round['last_raise']) {
            $round['last_raise'] = $increase;
        }
        $round['to_call'] = $total;
        $round['acted_at'][$actor] = $total;
    }

    public static function pending(array $round, ChipLedger $chips, array $live): array
    {
        $capable = array_values(array_filter($live, static fn (string $id): bool => $chips->balance(Seats::wallet($id)) > 0));

        return array_values(array_filter($capable, static fn (string $id): bool =>
            $round['street'][$id] < $round['to_call'] || (count($capable) > 1 && $round['acted_at'][$id] === -1)));
    }
}
