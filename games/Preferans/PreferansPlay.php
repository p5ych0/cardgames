<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\Preferans;

use P5ych0\CardGames\Games\Common\Cards;
use P5ych0\CardGames\Games\Common\Seats;

final class PreferansPlay
{
    public static function bid(PreferansGame $game, string $actor, string $bid): void
    {
        $state = &$game->state;
        $state['bids'][] = ['actor' => $actor, 'bid' => $bid];
        $auction = self::auction($game);
        if (!$auction['complete']) {
            $state['actor'] = $auction['actor'];

            return;
        }
        $state['kitty'] = $game->table->codes('kitty');
        if ($auction['leader'] === '') {
            $state['contract'] = 'raspasy';
            self::begin($game, false);
        } else {
            $state['declarer'] = $state['actor'] = $auction['leader'];
            $game->table->moveAll('kitty', Seats::hand($state['declarer']));
            $state['phase'] = 'declare';
        }
    }

    public static function declare(PreferansGame $game, string $contract, array $discard): void
    {
        $state = &$game->state;
        foreach ($discard as $value) {
            $zone = Seats::hand($state['declarer']);
            $game->table->move($game->table->select($value, $zone), $zone, 'discard');
        }
        $state['contract'] = $contract;
        if ($contract === 'misere') {
            self::begin($game, count($game->setup->players) === 2 || ($game->setup->options['misere-open'] && $state['first'] !== $state['declarer']));
        } else {
            $state['phase'] = 'whist';
            $state['actor'] = self::defenders($game)[0];
        }
    }

    public static function whist(PreferansGame $game, string $actor, string $choice): void
    {
        $state = &$game->state;
        $defenders = self::defenders($game);
        if (count($game->setup->players) === 2) {
            self::twoPlayerWhist($game, $actor, $choice);

            return;
        }
        if ($state['phase'] === 'half') {
            self::answerHalfWhist($game, $actor, $choice);

            return;
        }
        if ($choice === 'half') {
            $state['half_whister'] = $actor;
            $state['whists'][$actor] = 'half';
            $state['phase'] = 'half';
            $state['actor'] = $defenders[0] === $actor ? $defenders[1] : $defenders[0];

            return;
        }
        $state['whists'][$actor] = $choice;
        if ($state['whists'][$defenders[1]] === '') {
            $state['actor'] = $defenders[1];

            return;
        }
        $whisters = self::whisters($game);
        if ($whisters === []) {
            self::finish($game, 'unopposed');
        } elseif (count($whisters) === 2) {
            self::begin($game, false);
        } else {
            $state['phase'] = 'mode';
            $state['actor'] = $whisters[0];
        }
    }

    private static function twoPlayerWhist(PreferansGame $game, string $actor, string $choice): void
    {
        $game->state['whists'][$actor] = $choice;
        $game->state['half_whister'] = $choice === 'half' ? $actor : '';
        if ($choice === 'whist') {
            self::begin($game, true);
        } else {
            self::finish($game, $choice === 'half' ? 'half' : 'unopposed');
        }
    }

    private static function answerHalfWhist(PreferansGame $game, string $actor, string $choice): void
    {
        if ($choice === 'accept-half') {
            self::finish($game, 'half');

            return;
        }
        $state = &$game->state;
        $state['excluded'] = $state['half_whister'];
        $state['whists'][$state['half_whister']] = 'pass';
        $state['whists'][$actor] = 'whist';
        $state['phase'] = 'mode';
    }

    public static function begin(PreferansGame $game, bool $open): void
    {
        $game->state['phase'] = 'play';
        $game->state['open'] = $open;
        self::lead($game);
    }

    public static function play(PreferansGame $game, string $value): void
    {
        $state = &$game->state;
        $zone = Seats::hand($state['turn']);
        $id = $game->table->select($value, $zone);
        $state['trick'][$state['turn']] = $id;
        $game->table->move($id, $zone, 'trick');
        if ($state['contract'] === 'misere' && $game->setup->options['misere-open']) {
            $state['open'] = true;
        }
        $ids = Seats::ids($game->setup);
        $order = PreferansSeats::order($ids, $state['dealer'], $state['contract'], $state['log']);
        if (count($state['trick']) < count($order)) {
            $state['turn'] = $order[count($state['trick'])];
            self::actor($game);

            return;
        }
        $cards = array_map($game->table->code(...), $state['trick']);
        $winner = Tricks::winner($cards, self::forced($game), Contracts::trump($state['contract']));
        $state['log'][] = ['cards' => $cards, 'winner' => $winner];
        ++$state['tricks'][$winner];
        $game->table->moveAll('trick', 'won-' . $winner);
        $state['trick'] = [];
        if (count($state['log']) === 10) {
            self::finish($game, 'played');

            return;
        }
        self::lead($game);
    }

    public static function finish(PreferansGame $game, string $resolution): void
    {
        $state = &$game->state;
        $record = PreferansRecord::current($game, $resolution);
        $state['ledger'] = PreferansScore::apply($state['ledger'], $record, Seats::ids($game->setup), $game->setup->options, $state['leningrad']);
        $state['history'][] = $record;
        $state['phase'] = $state['hand'] === $game->setup->options['hands'] || array_sum($state['ledger']['pool']) >= count($game->setup->players) * $game->setup->options['pool'] ? 'finished' : 'between';
    }

    public static function auction(PreferansGame $game): array
    {
        $bidders = PreferansSeats::bidders(Seats::ids($game->setup), $game->state['dealer']);

        return Auction::read($game->state['bids'], $bidders, $bidders[0], self::minimum($game));
    }

    public static function minimum(PreferansGame $game): int
    {
        return $game->state['auction_min'];
    }

    public static function defenders(PreferansGame $game): array
    {
        $bidders = PreferansSeats::bidders(Seats::ids($game->setup), $game->state['dealer']);

        return array_slice(Seats::after($bidders, $game->state['declarer']), 0, -1);
    }

    public static function whisters(PreferansGame $game): array
    {
        return $game->state['declarer'] === '' ? [] : array_values(array_filter(self::defenders($game), static fn (string $id): bool => $game->state['whists'][$id] === 'whist'));
    }

    public static function forced(PreferansGame $game): string
    {
        return count($game->setup->players) !== 2 && $game->state['contract'] === 'raspasy' && count($game->state['log']) < 2
            ? Cards::suit($game->state['kitty'][count($game->state['log'])]) : '';
    }

    private static function lead(PreferansGame $game): void
    {
        $state = &$game->state;
        $ids = Seats::ids($game->setup);
        $order = PreferansSeats::order($ids, $state['dealer'], $state['contract'], $state['log']);
        if (count($order) === 4) {
            $card = $game->table->ids('kitty')[0];
            $state['trick'][$state['dealer']] = $card;
            $game->table->move($card, 'kitty', 'trick');
        }
        $state['turn'] = $order[count($state['trick'])];
        self::actor($game);
    }

    private static function actor(PreferansGame $game): void
    {
        $game->state['actor'] = PreferansSeats::actor(Seats::ids($game->setup), $game->state);
    }
}
