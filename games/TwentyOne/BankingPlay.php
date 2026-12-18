<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\TwentyOne;

use P5ych0\CardGames\Games\Common\Cards;
use P5ych0\CardGames\Games\Common\Seats;

final readonly class BankingPlay
{
    public function __construct(private TwentyOneGame $game)
    {
    }

    public function round(bool $next): void
    {
        $game = $this->game;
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
        if ((new BankingShoe($game))->prepare($next)) {
            $this->beginBetting();
        }
    }

    public function beginBetting(): void
    {
        $game = $this->game;
        $game->state['phase'] = 'betting';
        $this->nextBet();
    }

    public function bet(string $actor, ?int $amount): void
    {
        $game = $this->game;
        if ($amount !== null) {
            $bet = 2 * $amount;
            $cover = $game->state['blackjack'] ? 3 * $amount : $bet;
            (new BankingMoney($game))->reserve($actor, $bet, $cover);
            $game->state['hands'][$actor][] = self::hand(Seats::hand($actor) . '-0', $bet, $cover, false, false);
        }
        array_shift($game->state['pending']);
        $this->nextBet();
    }

    public function insure(string $actor, bool $accept): void
    {
        $game = $this->game;
        if ($accept) {
            $bet = intdiv($game->state['hands'][$actor][0]['bet'], 2);
            (new BankingMoney($game))->reserve($actor, $bet, 2 * $bet);
            $game->state['insurance'][$actor] = ['bet' => $bet];
        }
        array_shift($game->state['pending']);
        if ($game->state['pending'] === []) {
            $this->peek();
        } else {
            $game->state['actor'] = $game->state['pending'][0];
        }
    }

    public function play(string $actor, string $action): void
    {
        $game = $this->game;
        $state = &$game->state;
        if ($state['phase'] === 'bank') {
            if ($action === 'hit') {
                $game->table->draw('dealer');
                $value = HandValue::of($game->table->codes('dealer'), false, $game->setup->options);
                if (!$value['bust'] && !$value['golden'] && $value['total'] < 21) {
                    return;
                }
            }
            (new BankingMoney($game))->settle();

            return;
        }
        $index = $state['hand_index'];
        $hand = &$state['hands'][$actor][$index];
        if ($action === 'split') {
            $this->split($actor, $index);
        } elseif ($action === 'surrender') {
            $hand['status'] = 'surrender';
        } elseif ($action === 'stand') {
            $hand['status'] = 'stand';
        } else {
            if ($action === 'double') {
                (new BankingMoney($game))->reserve($actor, $hand['bet'], $hand['bet']);
                $hand['cover'] += $hand['bet'];
                $hand['bet'] *= 2;
                $hand['doubled'] = true;
            }
            $game->table->draw($hand['zone']);
            $this->mark($hand);
            if ($action === 'double' && $hand['status'] === 'ready') {
                $hand['status'] = 'stand';
            }
        }
        $this->players();
    }

    private function nextBet(): void
    {
        $game = $this->game;
        while ($game->state['pending'] !== []) {
            $id = $game->state['pending'][0];
            if ((new BankingMoney($game))->maximum($id) >= $game->setup->options['min-bet']) {
                $game->state['actor'] = $id;

                return;
            }
            array_shift($game->state['pending']);
        }
        $betters = array_values(array_filter($game->state['order'], static fn (string $id): bool => $game->state['hands'][$id] !== []));
        if ($betters === []) {
            (new BankingMoney($game))->settle();

            return;
        }
        for ($round = 0; $round < ($game->state['blackjack'] ? 2 : 1); ++$round) {
            foreach ($betters as $id) {
                $game->table->draw($game->state['hands'][$id][0]['zone']);
            }
            $game->table->draw('dealer');
        }
        foreach ($betters as $id) {
            $this->mark($game->state['hands'][$id][0]);
        }
        if ($game->state['blackjack'] && $game->setup->options['insurance'] && Cards::rank($game->table->codes('dealer')[0]) === 14) {
            $game->state['phase'] = 'insurance';
            $game->state['pending'] = $betters;
            $game->state['actor'] = $betters[0];
        } else {
            $this->peek();
        }
    }

    private function peek(): void
    {
        $game = $this->game;
        $dealer = HandValue::of($game->table->codes('dealer'), $game->state['blackjack'], $game->setup->options);
        if ($dealer['natural']) {
            foreach ($game->state['hands'] as &$hands) {
                foreach ($hands as &$hand) {
                    $hand['status'] = 'stand';
                }
            }
            (new BankingMoney($game))->settle();
        } else {
            $this->players();
        }
    }

    private function players(): void
    {
        $game = $this->game;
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
        (new BankingMoney($game))->settle();
    }

    private function split(string $actor, int $index): void
    {
        $game = $this->game;
        $old = &$game->state['hands'][$actor][$index];
        $zone = Seats::hand($actor) . '-' . count($game->state['hands'][$actor]);
        $aces = Cards::rank($game->table->codes($old['zone'])[0]) === 14;
        (new BankingMoney($game))->reserve($actor, $old['bet'], $old['bet']);
        $new = self::hand($zone, $old['bet'], $old['bet'], true, $aces);
        $old['split'] = true;
        $old['aces'] = $aces;
        $game->table->move($game->table->ids($old['zone'])[1], $old['zone'], $zone);
        $game->table->draw($old['zone']);
        $game->table->draw($zone);
        $this->mark($old);
        $this->mark($new);
        array_splice($game->state['hands'][$actor], $index + 1, 0, [$new]);
    }

    private static function hand(string $zone, int $bet, int $cover, bool $split, bool $aces): array
    {
        return ['zone' => $zone, 'bet' => $bet, 'cover' => $cover, 'split' => $split, 'aces' => $aces, 'doubled' => false, 'status' => 'ready'];
    }

    private function mark(array &$hand): void
    {
        $game = $this->game;
        $value = HandValue::of($game->table->codes($hand['zone']), $game->state['blackjack'], $game->setup->options, $hand['split']);
        if ($value['bust']) {
            $hand['status'] = 'bust';
        } elseif ($value['total'] >= 21 || $value['golden'] || $hand['aces']) {
            $hand['status'] = 'stand';
        }
    }
}
