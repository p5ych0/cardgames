<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\TwentyOne;

use P5ych0\CardGames\Games\Common\Cards;
use P5ych0\CardGames\Games\Common\DealFlow;
use P5ych0\CardGames\Games\Common\Seats;

final class BankingPlay
{
    public static function round(TwentyOneGame $game, bool $next): void
    {
        $state = &$game->state;
        $ids = Seats::ids($game->setup);
        if ($next) {
            ++$state['hand'];
            if (!$state['blackjack'] && $game->setup->options['rotate-bank']) {
                $eligible = array_values(array_filter($ids, static fn (string $id): bool => $state['chips'][Seats::wallet($id)] >= 2 * $game->setup->options['min-bet']));
                $state['banker'] = Seats::next($ids, $state['banker'], $eligible);
            }
        }
        $state['before'] = $state['chips'];
        $state['hands'] = array_fill_keys($ids, []);
        $state['insurance'] = [];
        $state['hand_index'] = 0;
        $state['order'] = $state['blackjack'] ? $ids : array_values(array_filter(Seats::after($ids, $state['banker']), static fn (string $id): bool => $id !== $state['banker']));
        $state['pending'] = $state['order'];
        [$seat, $cutter, $automatic] = BankingDeal::policy($game);
        if (DealFlow::prepare($game, $seat, $cutter, 1, $automatic)) {
            self::beginBetting($game);
        }
    }

    public static function beginBetting(TwentyOneGame $game): void
    {
        $game->state['phase'] = 'betting';
        self::nextBet($game);
    }

    public static function bet(TwentyOneGame $game, string $actor, ?int $amount): void
    {
        if ($amount !== null) {
            $bet = 2 * $amount;
            $cover = $game->state['blackjack'] ? 3 * $amount : $bet;
            BankingMoney::reserve($game, $actor, $bet, $cover);
            $game->state['hands'][$actor][] = self::hand(Seats::hand($actor) . '-0', $bet, $cover, false, false);
        }
        array_shift($game->state['pending']);
        self::nextBet($game);
    }

    public static function insure(TwentyOneGame $game, string $actor, bool $accept): void
    {
        if ($accept) {
            $bet = intdiv($game->state['hands'][$actor][0]['bet'], 2);
            BankingMoney::reserve($game, $actor, $bet, 2 * $bet);
            $game->state['insurance'][$actor] = ['bet' => $bet];
        }
        array_shift($game->state['pending']);
        if ($game->state['pending'] === []) {
            self::peek($game);
        } else {
            $game->state['actor'] = $game->state['pending'][0];
        }
    }

    public static function play(TwentyOneGame $game, string $actor, string $action): void
    {
        $state = &$game->state;
        if ($state['phase'] === 'bank') {
            if ($action === 'hit') {
                $game->table->draw('dealer');
                $value = HandValue::of($game->table->codes('dealer'), false, $game->setup->options);
                if (!$value['bust'] && !$value['golden'] && $value['total'] < 21) {
                    return;
                }
            }
            BankingMoney::settle($game);

            return;
        }
        $index = $state['hand_index'];
        $hand = &$state['hands'][$actor][$index];
        if ($action === 'split') {
            self::split($game, $actor, $index);
        } elseif ($action === 'surrender') {
            $hand['status'] = 'surrender';
        } elseif ($action === 'stand') {
            $hand['status'] = 'stand';
        } else {
            if ($action === 'double') {
                BankingMoney::reserve($game, $actor, $hand['bet'], $hand['bet']);
                $hand['cover'] += $hand['bet'];
                $hand['bet'] *= 2;
                $hand['doubled'] = true;
            }
            $game->table->draw($hand['zone']);
            self::mark($game, $hand);
            if ($action === 'double' && $hand['status'] === 'ready') {
                $hand['status'] = 'stand';
            }
        }
        self::players($game);
    }

    private static function nextBet(TwentyOneGame $game): void
    {
        while ($game->state['pending'] !== []) {
            $id = $game->state['pending'][0];
            if (BankingMoney::maximum($game, $id) >= $game->setup->options['min-bet']) {
                $game->state['actor'] = $id;

                return;
            }
            array_shift($game->state['pending']);
        }
        $betters = array_values(array_filter($game->state['order'], static fn (string $id): bool => $game->state['hands'][$id] !== []));
        if ($betters === []) {
            BankingMoney::settle($game);

            return;
        }
        for ($round = 0; $round < ($game->state['blackjack'] ? 2 : 1); ++$round) {
            foreach ($betters as $id) {
                $game->table->draw($game->state['hands'][$id][0]['zone']);
            }
            $game->table->draw('dealer');
        }
        foreach ($betters as $id) {
            self::mark($game, $game->state['hands'][$id][0]);
        }
        if ($game->state['blackjack'] && $game->setup->options['insurance'] && Cards::rank($game->table->codes('dealer')[0]) === 14) {
            $game->state['phase'] = 'insurance';
            $game->state['pending'] = $betters;
            $game->state['actor'] = $betters[0];
        } else {
            self::peek($game);
        }
    }

    private static function peek(TwentyOneGame $game): void
    {
        $dealer = HandValue::of($game->table->codes('dealer'), $game->state['blackjack'], $game->setup->options);
        if ($dealer['natural']) {
            foreach ($game->state['hands'] as &$hands) {
                foreach ($hands as &$hand) {
                    $hand['status'] = 'stand';
                }
            }
            BankingMoney::settle($game);
        } else {
            self::players($game);
        }
    }

    private static function players(TwentyOneGame $game): void
    {
        $game->state['pending'] = [];
        foreach ($game->state['order'] as $id) {
            foreach ($game->state['hands'][$id] as $index => $hand) {
                if ($hand['status'] === 'ready') {
                    $game->state['phase'] = 'player';
                    $game->state['actor'] = $id;
                    $game->state['hand_index'] = $index;

                    return;
                }
            }
        }
        if (!$game->state['blackjack']) {
            $game->state['phase'] = 'bank';
            $game->state['actor'] = $game->state['banker'];

            return;
        }
        $needsDealer = false;
        foreach ($game->state['hands'] as $hands) {
            foreach ($hands as $hand) {
                $value = HandValue::of($game->table->codes($hand['zone']), true, $game->setup->options, $hand['split']);
                $needsDealer = $needsDealer || (!$value['bust'] && !$value['natural'] && $hand['status'] !== 'surrender');
            }
        }
        while ($needsDealer) {
            $value = HandValue::of($game->table->codes('dealer'), true, $game->setup->options);
            if ($value['total'] > 17 || ($value['total'] === 17 && (!$value['soft'] || !$game->setup->options['hit-soft-17']))) {
                break;
            }
            $game->table->draw('dealer');
        }
        BankingMoney::settle($game);
    }

    private static function split(TwentyOneGame $game, string $actor, int $index): void
    {
        $old = &$game->state['hands'][$actor][$index];
        $zone = Seats::hand($actor) . '-' . count($game->state['hands'][$actor]);
        $aces = Cards::rank($game->table->codes($old['zone'])[0]) === 14;
        BankingMoney::reserve($game, $actor, $old['bet'], $old['bet']);
        $new = self::hand($zone, $old['bet'], $old['bet'], true, $aces);
        $old['split'] = true;
        $old['aces'] = $aces;
        $game->table->move($game->table->ids($old['zone'])[1], $old['zone'], $zone);
        $game->table->draw($old['zone']);
        $game->table->draw($zone);
        self::mark($game, $old);
        self::mark($game, $new);
        array_splice($game->state['hands'][$actor], $index + 1, 0, [$new]);
    }

    private static function hand(string $zone, int $bet, int $cover, bool $split, bool $aces): array
    {
        return ['zone' => $zone, 'bet' => $bet, 'cover' => $cover, 'split' => $split, 'aces' => $aces, 'doubled' => false, 'status' => 'ready'];
    }

    private static function mark(TwentyOneGame $game, array &$hand): void
    {
        $value = HandValue::of($game->table->codes($hand['zone']), $game->state['blackjack'], $game->setup->options, $hand['split']);
        if ($value['bust']) {
            $hand['status'] = 'bust';
        } elseif ($value['total'] >= 21 || $value['golden'] || $hand['aces']) {
            $hand['status'] = 'stand';
        }
    }
}
