<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\Preferans;

use P5ych0\CardGames\Game\ScoreValue;
use P5ych0\CardGames\Games\Common\Cards;
use P5ych0\CardGames\Games\Common\Seats;

final class PreferansScore
{
    public static function initial(array $ids): array
    {
        return ['pool' => array_fill_keys($ids, 0), 'mountain' => array_fill_keys($ids, 0),
            'whists' => array_fill_keys($ids, array_fill_keys($ids, 0)), 'raspasy_streak' => 0];
    }

    public static function apply(array $ledger, array $record, array $ids, array $options, bool $leningrad): array
    {
        if ($record['contract'] === 'raspasy') {
            return self::raspasy($ledger, $record, $ids, $options, $leningrad);
        }
        $record = PreferansDealerWhist::scoringRecord($record);
        $ledger['raspasy_streak'] = 0;
        $declarer = $record['declarer'];
        $price = Contracts::cost($record['contract']);
        $whistPrice = $price * ($leningrad ? 2 : 1);
        if ($record['contract'] === 'misere') {
            $missing = $record['tricks'][$declarer];
        } else {
            $missing = $record['resolution'] === 'played'
                ? max(0, Contracts::level($record['contract']) - $record['tricks'][$declarer]) : 0;
        }
        if ($missing === 0) {
            self::credit($ledger, $declarer, $price, $ids, $options['pool'], $leningrad);
        } else {
            $ledger['mountain'][$declarer] += $missing * $whistPrice;
        }
        if ($record['contract'] === 'misere') {
            return $ledger;
        }
        if (count($ids) === 4) {
            self::dealerPayments($ledger, $record, $options, $missing, $whistPrice);
        }

        return self::defence($ledger, $record, $ids, $options, $missing, $whistPrice);
    }

    private static function dealerPayments(array &$ledger, array $record, array $options, int $missing, int $price): void
    {
        $declarer = $record['declarer'];
        $displaced = $record['dealer_hand'];
        if ($displaced !== '' && $displaced !== $record['excluded']) {
            $ledger['whists'][$displaced][$declarer] += $missing * $price;
        }
        $bonus = $options['dealer-kitty'] ? self::kittyBonus($record['kitty']) : 0;
        // An active dealer already receives consolation through ordinary whist payments.
        $consolation = $displaced === '' ? $missing : 0;
        $ledger['whists'][$record['dealer']][$declarer] += ($consolation + $bonus) * $price;
    }

    private static function raspasy(array $ledger, array $record, array $ids, array $options, bool $leningrad): array
    {
        ++$ledger['raspasy_streak'];
        $step = min($options['raspasy-limit'], $ledger['raspasy_streak']);
        $price = ($leningrad ? 2 : 1) * match ($options['raspasy-progression']) {
            'arithmetic' => $step,
            'geometric' => 2 ** ($step - 1),
            default => 1,
        };
        $humanTricks = array_intersect_key($record['tricks'], array_flip($ids));
        $amnesty = $options['amnesty'] ? min($humanTricks) : 0;
        foreach ($ids as $id) {
            $ledger['mountain'][$id] += ($record['tricks'][$id] - $amnesty) * $price;
            if ($record['tricks'][$id] === 0) {
                self::credit($ledger, $id, $price, $ids, $options['pool'], $leningrad);
            }
        }

        return $ledger;
    }

    private static function defence(
        array $ledger,
        array $record,
        array $ids,
        array $options,
        int $missing,
        int $price,
    ): array {
        $declarer = $record['declarer'];
        $quota = Contracts::quota($record['contract']);
        if ($record['resolution'] === 'unopposed') {
            return $ledger;
        }
        if ($record['resolution'] === 'half') {
            $ledger['whists'][$record['half_whister']][$declarer] += intdiv($quota * $price, 2);

            return $ledger;
        }
        $sittingDealer = count($ids) === 4 ? (($record['dealer_hand'] ?? '') ?: $record['dealer']) : '';
        $defenders = array_values(array_diff($ids, [$declarer, $sittingDealer]));
        $total = array_sum(array_intersect_key($record['tricks'], array_flip($defenders)));
        if (count($ids) === 2) {
            $total += $record['tricks'][PreferansSeats::DUMMY];
        }
        self::whistPayments($ledger, $record, $defenders, $options, $total, $missing, $price);
        $liability = $options['responsibility'] === 'half' ? intdiv($price, 2) : $price;
        self::defenceShortfall($ledger, $record, $total, $quota, $liability);

        return $ledger;
    }

    private static function whistPayments(
        array &$ledger,
        array $record,
        array $defenders,
        array $options,
        int $total,
        int $missing,
        int $price,
    ): void {
        $whisters = $record['whisters'];
        $share = count($defenders) === 2 && count($whisters) === 1 && $missing > 0
            && $options['gentleman'] && $record['excluded'] === '';
        foreach ($defenders as $id) {
            if ($share) {
                $payment = intdiv(($total + 2 * $missing) * $price, 2);
            } else {
                $tricks = in_array($id, $whisters, true)
                    ? (count($whisters) === 1 ? $total : $record['tricks'][$id]) : 0;
                $consolation = $id === $record['excluded'] ? 0 : $missing;
                $payment = ($tricks + $consolation) * $price;
            }
            $ledger['whists'][$id][$record['declarer']] += $payment;
        }
    }

    private static function defenceShortfall(array &$ledger, array $record, int $total, int $quota, int $liability): void
    {
        if ($total >= $quota) {
            return;
        }
        $whisters = $record['whisters'];
        if (count($whisters) === 1) {
            $ledger['mountain'][$whisters[0]] += ($quota - $total) * $liability;
        } elseif ($quota === 1) {
            $ledger['mountain'][$whisters[1]] += $liability;
        } else {
            foreach ($whisters as $id) {
                $ledger['mountain'][$id] += max(0, intdiv($quota, 2) - $record['tricks'][$id]) * $liability;
            }
        }
    }

    /** Exact projected settlement includes unfinished pools, so intermediate scores also balance to zero. */
    public static function totals(array $ledger, int $target, bool $leningrad): array
    {
        $mountains = [];
        foreach ($ledger['mountain'] as $id => $mountain) {
            $mountains[$id] = $mountain + ($target - $ledger['pool'][$id]) * ($leningrad ? 2 : 1);
        }
        $count = count($mountains);
        $sum = array_sum($mountains);
        $totals = [];
        foreach ($mountains as $id => $mountain) {
            $net = array_sum($ledger['whists'][$id]);
            foreach ($ledger['whists'] as $against) {
                $net -= $against[$id];
            }
            $totals[$id] = new ScoreValue(($count === 2 ? 20 : 10) * ($sum - $count * $mountain) + $count * $net, $count);
        }

        return $totals;
    }

    private static function credit(array &$ledger, string $id, int $points, array $ids, int $target, bool $leningrad): void
    {
        if ($leningrad) {
            $ledger['pool'][$id] += $points;

            return;
        }
        $own = min($points, $target - $ledger['pool'][$id]);
        $ledger['pool'][$id] += $own;
        $points -= $own;
        $order = Seats::after($ids, $id);
        while ($points > 0) {
            $help = array_values(array_filter($order, static fn (string $other): bool => $ledger['pool'][$other] < $target));
            if ($help === []) {
                $ledger['mountain'][$id] -= $points;

                return;
            }
            $maximum = max(array_intersect_key($ledger['pool'], array_flip($help)));
            $recipient = array_values(array_filter($help, static fn (string $other): bool => $ledger['pool'][$other] === $maximum))[0];
            $credit = min($points, $target - $ledger['pool'][$recipient]);
            $ledger['pool'][$recipient] += $credit;
            $ledger['whists'][$id][$recipient] += 10 * $credit;
            $points -= $credit;
        }
    }

    private static function kittyBonus(array $kitty): int
    {
        $ranks = array_map(Cards::rank(...), $kitty);
        rsort($ranks);
        $sameSuit = Cards::suit($kitty[0]) === Cards::suit($kitty[1]);

        return match (true) {
            $ranks === [14, 14] => 3,
            $sameSuit && $ranks === [14, 13] => 2,
            $ranks[0] === 14, $sameSuit && $ranks === [13, 12] => 1,
            default => 0,
        };
    }
}
