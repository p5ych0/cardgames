<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\TwentyOne;

use P5ych0\CardGames\Components\ChipLedger;
use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Games\Common\DealFlow;
use P5ych0\CardGames\Games\Common\Seats;
use P5ych0\CardGames\Games\Common\State;
use P5ych0\CardGames\Support\Validate;

final class BankingState
{
    public static function initial(GameSetup $setup, bool $blackjack): array
    {
        $ids = Seats::ids($setup);
        $chips = ['escrow' => 0, ...array_fill_keys(array_map(Seats::wallet(...), $ids), 2 * $setup->options['stack'])];
        if ($blackjack) {
            $chips['bank'] = 2 * $setup->options['bank'];
        }

        return ['blackjack' => $blackjack, 'phase' => 'betting', 'hand' => 1, 'hand_index' => 0,
            'banker' => $blackjack ? '' : $ids[0], 'actor' => $ids[0], 'chips' => $chips, 'before' => $chips,
            'order' => [], 'pending' => [], 'hands' => [], 'insurance' => [], 'history' => []];
    }

    public static function validate(TwentyOneGame $game, bool $blackjack): void
    {
        $state = $game->state;
        $initial = self::initial($game->setup, $blackjack);
        State::shape($state, $initial);
        self::positions($game, $initial);
        $boundary = in_array($state['phase'], ['between', 'finished'], true);
        $balances = self::history($game, $initial, $boundary);
        $record = self::currentRecord($game);
        BankingRecord::validate($game, $record, $state['phase'] !== 'betting' && !(new DealFlow($game))->pending(), $boundary);
        self::zones($game, $record);
        self::balances($game, $record, $balances, $boundary);
        (new BankingDeal($game))->validate();
        self::actor($game, $record);
    }

    private static function positions(TwentyOneGame $game, array $initial): void
    {
        $state = $game->state;
        $ids = Seats::ids($game->setup);
        $blackjack = $initial['blackjack'];
        State::require($state['blackjack'] === $blackjack && in_array($state['phase'], ['shuffle', 'cut', 'deal', 'betting', 'insurance', 'player', 'bank', 'between', 'finished'], true));
        State::require($blackjack ? $state['banker'] === '' && $state['phase'] !== 'bank' : in_array($state['banker'], $ids, true));
        State::require(in_array($state['actor'], $ids, true));
        State::integer($state['hand'], 1, $game->setup->options['hands']);
        State::integer($state['hand_index'], 0, ($game->setup->options['max-split-hands'] ?? 1) - 1);
        $order = $blackjack ? $ids : array_values(array_filter(Seats::after($ids, $state['banker']), static fn (string $id): bool => $id !== $state['banker']));
        State::require($state['order'] === $order);
        if (in_array($state['phase'], ['player', 'bank', 'between', 'finished'], true)) {
            State::require($state['pending'] === []);
        }
        $chips = new ChipLedger($state['chips']);
        Validate::keys($state['chips'], array_keys($initial['chips']));
        State::require($chips->total() === array_sum($initial['chips']));
    }

    private static function history(TwentyOneGame $game, array $initial, bool $boundary): array
    {
        $state = $game->state;
        $blackjack = $state['blackjack'];
        State::require(array_is_list($state['history']) && count($state['history']) === $state['hand'] - (int) !$boundary);
        $balances = $initial['chips'];
        foreach ($state['history'] as $record) {
            State::require(is_array($record));
            State::shape($record, ['before' => [], 'banker' => '', 'dealer' => [], 'hands' => [], 'insurance' => [], 'shoe' => 0, 'physical' => [], 'after' => [], 'payouts' => []]);
            State::require($record['before'] === $balances);
            BankingRecord::validate($game, $record, true, true);
            $computed = BankingMoney::settlement($record, $blackjack, $game->setup->options);
            State::require($record['after'] === $computed['after'] && $record['payouts'] === $computed['payouts']);
            $balances = $computed['after'];
        }

        return $balances;
    }

    public static function currentRecord(TwentyOneGame $game): array
    {
        $state = $game->state;
        $ids = Seats::ids($game->setup);
        $record = ['before' => $state['before'], 'banker' => $state['banker'], 'dealer' => $game->table->codes('dealer'), 'hands' => [], 'insurance' => $state['insurance'],
            'shoe' => count($game->dealer->snapshot()['rounds']), 'physical' => $game->table->snapshot()['zones']];
        Validate::keys($state['hands'], $ids);
        foreach ($state['hands'] as $id => $hands) {
            State::require(is_array($hands) && array_is_list($hands));
            $record['hands'][$id] = [];
            foreach ($hands as $hand) {
                State::require(is_array($hand) && is_string($hand['zone'] ?? null));
                $record['hands'][$id][] = [...$hand, 'cards' => $game->table->codes($hand['zone'])];
            }
        }

        return $record;
    }

    private static function zones(TwentyOneGame $game, array $record): void
    {
        $used = [];
        foreach ($record['hands'] as $hands) {
            foreach ($hands as $hand) {
                $used[] = $hand['zone'];
            }
        }
        foreach ($game->table->snapshot()['zones'] as $zone => $cards) {
            State::require($zone === 'dealer' || in_array($zone, $used, true) || $cards === []);
        }
        (new BankingShoe($game))->validate($record);
    }

    private static function balances(TwentyOneGame $game, array $record, array $balances, bool $boundary): void
    {
        $state = $game->state;
        if ($boundary) {
            $last = $state['history'][array_key_last($state['history'])];
            State::require($record === array_diff_key($last, ['after' => true, 'payouts' => true]) && $state['chips'] === $balances);
            State::require(($state['phase'] === 'finished') === ($state['hand'] === $game->setup->options['hands'] || !(new BankingMoney($game))->canContinue()));
        } else {
            State::require($state['before'] === $balances);
            $reserved = new ChipLedger($balances);
            foreach ($state['hands'] as $id => $hands) {
                foreach ($hands as $hand) {
                    $reserved->transfer(Seats::wallet($id), 'escrow', $hand['bet']);
                    $reserved->transfer((new BankingMoney($game))->bank(), 'escrow', $hand['cover']);
                }
            }
            foreach ($state['insurance'] as $id => $insurance) {
                $reserved->transfer(Seats::wallet($id), 'escrow', $insurance['bet']);
                $reserved->transfer((new BankingMoney($game))->bank(), 'escrow', 2 * $insurance['bet']);
            }
            State::require($reserved->snapshot() === $state['chips']);
        }
    }

    public static function bettors(array $state): array
    {
        return array_values(array_filter($state['order'], static fn (string $id): bool => $state['hands'][$id] !== []));
    }

    private static function pending(TwentyOneGame $game, array $record): void
    {
        $state = $game->state;
        $insurance = $state['phase'] === 'insurance';
        $order = $insurance ? self::bettors($state) : $state['order'];
        $position = array_search($state['actor'], $order, true);
        State::require($position !== false && $state['pending'] === array_slice($order, $position));
        State::require($state['hand_index'] === 0);
        if ($insurance) {
            State::require($state['blackjack'] && $game->setup->options['insurance']
                && substr($record['dealer'][0], 1) === 'A');
            State::require(array_intersect($state['pending'], array_keys($state['insurance'])) === []);

            return;
        }
        State::require((new BankingMoney($game))->maximum($state['actor']) >= $game->setup->options['min-bet']);
        foreach ($state['pending'] as $id) {
            State::require($state['hands'][$id] === []);
        }
    }

    private static function actor(TwentyOneGame $game, array $record): void
    {
        $state = $game->state;
        $order = $state['order'];
        if (in_array($state['phase'], ['betting', 'insurance'], true)) {
            self::pending($game, $record);
        } elseif ($state['phase'] === 'player') {
            $ready = [];
            foreach ($order as $id) {
                foreach ($state['hands'][$id] as $index => $hand) {
                    if ($hand['status'] === 'ready') {
                        $ready[] = [$id, $index];
                    }
                }
            }
            State::require(($ready[0] ?? null) === [$state['actor'], $state['hand_index']]);
        } elseif ($state['phase'] === 'bank') {
            State::require($state['actor'] === $state['banker']);
            foreach ($state['hands'] as $hands) {
                foreach ($hands as $hand) {
                    State::require($hand['status'] !== 'ready');
                }
            }
        }
    }
}
