<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\Preferans;

use P5ych0\CardGames\Games\Common\Seats;

final class PreferansSeats
{
    // Player IDs cannot contain @, so an actual participant cannot impersonate the dummy.
    public const string DUMMY = '@dummy';

    public static function slots(array $ids): array
    {
        return count($ids) === 2 ? [...$ids, self::DUMMY] : $ids;
    }

    public static function dealer(array $ids, int $hand): string
    {
        return $ids[($hand + count($ids) - 2) % count($ids)];
    }

    public static function cutter(array $ids, string $dealer): string
    {
        return $ids[(array_search($dealer, $ids, true) + count($ids) - 1) % count($ids)];
    }

    public static function hands(array $ids, string $dealer): array
    {
        $order = Seats::after($ids, $dealer);

        return match (count($ids)) {
            2 => [self::DUMMY, ...$order],
            4 => array_slice($order, 0, 3),
            default => $order,
        };
    }

    public static function bidders(array $ids, string $dealer): array
    {
        return array_values(array_diff(self::hands($ids, $dealer), [self::DUMMY]));
    }

    public static function players(array $ids, string $dealer, string $contract): array
    {
        return count($ids) === 2 && $contract === 'raspasy' ? self::bidders($ids, $dealer) : self::hands($ids, $dealer);
    }

    public static function order(array $ids, string $dealer, string $contract, array $log): array
    {
        $players = self::players($ids, $dealer, $contract);
        $forced = count($ids) !== 2 && $contract === 'raspasy' && count($log) <= 2;
        $leader = $log === [] || $forced ? $players[0] : $log[array_key_last($log)]['winner'];
        $order = [$leader, ...array_slice(Seats::after($players, $leader), 0, -1)];

        return count($ids) === 4 && $contract === 'raspasy' && count($log) < 2 ? [$dealer, ...$order] : $order;
    }

    public static function actor(array $ids, array $state): string
    {
        if (count($ids) === 2 && $state['turn'] === self::DUMMY) {
            return array_values(array_diff($ids, [$state['declarer']]))[0];
        }
        $whisters = array_keys(array_filter($state['whists'], static fn (string $choice): bool => $choice === 'whist'));

        return $state['open'] && count($whisters) === 1 && $state['turn'] !== $state['declarer']
            ? $whisters[0] : (($state['dealer_hand'] ?? '') === $state['turn'] && in_array($state['dealer'], $whisters, true)
                ? $state['dealer'] : $state['turn']);
    }
}
