<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\TwentyOne;

use P5ych0\CardGames\Games\Common\Cards;
use P5ych0\CardGames\Games\Common\Seats;

final class BankingPlay
{
    public static function round(TwentyOneGame $g, bool $next): void
    {
        $s = &$g->state;
        $ids = Seats::ids($g->setup);
        if ($next) {
            ++$s['hand'];
            $g->table->reset($g->services->random);
            if (!$s['blackjack'] && $g->setup->options['rotate-bank']) {
                $eligible = array_values(array_filter($ids, static fn (string $id): bool => $s['chips'][Seats::wallet($id)] >= 2 * $g->setup->options['min-bet']));
                $s['banker'] = Seats::next($ids, $s['banker'], $eligible);
            }
        }
        $s['before'] = $s['chips'];
        $s['hands'] = array_fill_keys($ids, []);
        $s['insurance'] = [];
        $s['hand_index'] = 0;
        $s['phase'] = 'betting';
        $s['order'] = $s['blackjack'] ? $ids : array_values(array_filter(Seats::after($ids, $s['banker']), static fn (string $id): bool => $id !== $s['banker']));
        $s['pending'] = $s['order'];
        self::nextBet($g);
    }

    public static function bet(TwentyOneGame $g, string $actor, ?int $amount): void
    {
        if ($amount !== null) {
            $bet = 2 * $amount;
            $cover = $g->state['blackjack'] ? 3 * $amount : $bet;
            BankingMoney::reserve($g, $actor, $bet, $cover);
            $g->state['hands'][$actor][] = self::hand(Seats::hand($actor) . '-0', $bet, $cover, false, false);
        }
        array_shift($g->state['pending']);
        self::nextBet($g);
    }

    public static function insure(TwentyOneGame $g, string $actor, bool $accept): void
    {
        if ($accept) {
            $bet = intdiv($g->state['hands'][$actor][0]['bet'], 2);
            BankingMoney::reserve($g, $actor, $bet, 2 * $bet);
            $g->state['insurance'][$actor] = ['bet' => $bet];
        }
        array_shift($g->state['pending']);
        if ($g->state['pending'] === []) {
            self::peek($g);
        } else {
            $g->state['actor'] = $g->state['pending'][0];
        }
    }

    public static function play(TwentyOneGame $g, string $actor, string $action): void
    {
        $s = &$g->state;
        if ($s['phase'] === 'bank') {
            if ($action === 'hit') {
                $g->table->draw('dealer');
                $value = HandValue::of($g->table->codes('dealer'), false, $g->setup->options);
                if (!$value['bust'] && !$value['golden'] && $value['total'] < 21) {
                    return;
                }
            }
            BankingMoney::settle($g);

            return;
        }
        $index = $s['hand_index'];
        $hand = &$s['hands'][$actor][$index];
        if ($action === 'split') {
            self::split($g, $actor, $index);
        } elseif ($action === 'surrender') {
            $hand['status'] = 'surrender';
        } elseif ($action === 'stand') {
            $hand['status'] = 'stand';
        } else {
            if ($action === 'double') {
                BankingMoney::reserve($g, $actor, $hand['bet'], $hand['bet']);
                $hand['cover'] += $hand['bet'];
                $hand['bet'] *= 2;
                $hand['doubled'] = true;
            }
            $g->table->draw($hand['zone']);
            self::mark($g, $hand);
            if ($action === 'double' && $hand['status'] === 'ready') {
                $hand['status'] = 'stand';
            }
        }
        self::players($g);
    }

    private static function nextBet(TwentyOneGame $g): void
    {
        while ($g->state['pending'] !== []) {
            $id = $g->state['pending'][0];
            if (BankingMoney::maximum($g, $id) >= $g->setup->options['min-bet']) {
                $g->state['actor'] = $id;

                return;
            }
            array_shift($g->state['pending']);
        }
        $betters = array_values(array_filter($g->state['order'], static fn (string $id): bool => $g->state['hands'][$id] !== []));
        if ($betters === []) {
            BankingMoney::settle($g);

            return;
        }
        for ($round = 0; $round < ($g->state['blackjack'] ? 2 : 1); ++$round) {
            foreach ($betters as $id) {
                $g->table->draw($g->state['hands'][$id][0]['zone']);
            }
            $g->table->draw('dealer');
        }
        foreach ($betters as $id) {
            self::mark($g, $g->state['hands'][$id][0]);
        }
        if ($g->state['blackjack'] && $g->setup->options['insurance'] && Cards::rank($g->table->codes('dealer')[0]) === 14) {
            $g->state['phase'] = 'insurance';
            $g->state['pending'] = $betters;
            $g->state['actor'] = $betters[0];
        } else {
            self::peek($g);
        }
    }

    private static function peek(TwentyOneGame $g): void
    {
        $dealer = HandValue::of($g->table->codes('dealer'), $g->state['blackjack'], $g->setup->options);
        if ($dealer['natural']) {
            foreach ($g->state['hands'] as &$hands) {
                foreach ($hands as &$hand) {
                    $hand['status'] = 'stand';
                }
            }
            BankingMoney::settle($g);
        } else {
            self::players($g);
        }
    }

    private static function players(TwentyOneGame $g): void
    {
        $g->state['pending'] = [];
        foreach ($g->state['order'] as $id) {
            foreach ($g->state['hands'][$id] as $index => $hand) {
                if ($hand['status'] === 'ready') {
                    $g->state['phase'] = 'player';
                    $g->state['actor'] = $id;
                    $g->state['hand_index'] = $index;

                    return;
                }
            }
        }
        if (!$g->state['blackjack']) {
            $g->state['phase'] = 'bank';
            $g->state['actor'] = $g->state['banker'];

            return;
        }
        $needsDealer = false;
        foreach ($g->state['hands'] as $hands) {
            foreach ($hands as $hand) {
                $value = HandValue::of($g->table->codes($hand['zone']), true, $g->setup->options, $hand['split']);
                $needsDealer = $needsDealer || (!$value['bust'] && !$value['natural'] && $hand['status'] !== 'surrender');
            }
        }
        while ($needsDealer) {
            $value = HandValue::of($g->table->codes('dealer'), true, $g->setup->options);
            if ($value['total'] > 17 || ($value['total'] === 17 && (!$value['soft'] || !$g->setup->options['hit-soft-17']))) {
                break;
            }
            $g->table->draw('dealer');
        }
        BankingMoney::settle($g);
    }

    private static function split(TwentyOneGame $g, string $actor, int $index): void
    {
        $old = &$g->state['hands'][$actor][$index];
        $zone = Seats::hand($actor) . '-' . count($g->state['hands'][$actor]);
        $aces = Cards::rank($g->table->codes($old['zone'])[0]) === 14;
        BankingMoney::reserve($g, $actor, $old['bet'], $old['bet']);
        $new = self::hand($zone, $old['bet'], $old['bet'], true, $aces);
        $old['split'] = true;
        $old['aces'] = $aces;
        $g->table->move($g->table->ids($old['zone'])[1], $old['zone'], $zone);
        $g->table->draw($old['zone']);
        $g->table->draw($zone);
        self::mark($g, $old);
        self::mark($g, $new);
        array_splice($g->state['hands'][$actor], $index + 1, 0, [$new]);
    }

    private static function hand(string $zone, int $bet, int $cover, bool $split, bool $aces): array
    {
        return ['zone' => $zone, 'bet' => $bet, 'cover' => $cover, 'split' => $split, 'aces' => $aces, 'doubled' => false, 'status' => 'ready'];
    }

    private static function mark(TwentyOneGame $g, array &$hand): void
    {
        $value = HandValue::of($g->table->codes($hand['zone']), $g->state['blackjack'], $g->setup->options, $hand['split']);
        if ($value['bust']) {
            $hand['status'] = 'bust';
        } elseif ($value['total'] >= 21 || $value['golden'] || $hand['aces']) {
            $hand['status'] = 'stand';
        }
    }
}
