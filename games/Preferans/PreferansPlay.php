<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\Preferans;

use P5ych0\CardGames\Games\Common\Cards;
use P5ych0\CardGames\Games\Common\Seats;

final class PreferansPlay
{
    public static function bid(PreferansGame $g, string $actor, string $bid): void
    {
        $s = &$g->state;
        $s['bids'][] = ['actor' => $actor, 'bid' => $bid];
        $auction = self::auction($g);
        if (!$auction['complete']) {
            $s['actor'] = $auction['actor'];

            return;
        }
        $s['kitty'] = $g->table->codes('kitty');
        if ($auction['leader'] === '') {
            $s['contract'] = 'raspasy';
            self::begin($g, false);
        } else {
            $s['declarer'] = $s['actor'] = $auction['leader'];
            $g->table->moveAll('kitty', Seats::hand($s['declarer']));
            $s['phase'] = 'declare';
        }
    }

    public static function declare(PreferansGame $g, string $contract, array $discard): void
    {
        $s = &$g->state;
        foreach ($discard as $value) {
            $zone = Seats::hand($s['declarer']);
            $g->table->move($g->table->select($value, $zone), $zone, 'discard');
        }
        $s['contract'] = $contract;
        if ($contract === 'misere') {
            self::begin($g, count($g->setup->players) === 2 || ($g->setup->options['misere-open'] && $s['first'] !== $s['declarer']));
        } else {
            $s['phase'] = 'whist';
            $s['actor'] = self::defenders($g)[0];
        }
    }

    public static function whist(PreferansGame $g, string $actor, string $choice): void
    {
        $s = &$g->state;
        $defenders = self::defenders($g);
        if (count($g->setup->players) === 2) {
            $s['whists'][$actor] = $choice;
            $s['half_whister'] = $choice === 'half' ? $actor : '';
            if ($choice === 'whist') {
                self::begin($g, true);
            } else {
                self::finish($g, $choice === 'half' ? 'half' : 'unopposed');
            }

            return;
        }
        if ($s['phase'] === 'half') {
            if ($choice === 'accept-half') {
                self::finish($g, 'half');

                return;
            }
            $s['excluded'] = $s['half_whister'];
            $s['whists'][$s['half_whister']] = 'pass';
            $s['whists'][$actor] = 'whist';
            $s['phase'] = 'mode';

            return;
        }
        if ($choice === 'half') {
            $s['half_whister'] = $actor;
            $s['whists'][$actor] = 'half';
            $s['phase'] = 'half';
            $s['actor'] = $defenders[0] === $actor ? $defenders[1] : $defenders[0];

            return;
        }
        $s['whists'][$actor] = $choice;
        if ($s['whists'][$defenders[1]] === '') {
            $s['actor'] = $defenders[1];

            return;
        }
        $whisters = self::whisters($g);
        if ($whisters === []) {
            self::finish($g, 'unopposed');
        } elseif (count($whisters) === 2) {
            self::begin($g, false);
        } else {
            $s['phase'] = 'mode';
            $s['actor'] = $whisters[0];
        }
    }

    public static function begin(PreferansGame $g, bool $open): void
    {
        $g->state['phase'] = 'play';
        $g->state['open'] = $open;
        self::lead($g);
    }

    public static function play(PreferansGame $g, string $value): void
    {
        $s = &$g->state;
        $zone = Seats::hand($s['turn']);
        $id = $g->table->select($value, $zone);
        $s['trick'][$s['turn']] = $id;
        $g->table->move($id, $zone, 'trick');
        if ($s['contract'] === 'misere' && $g->setup->options['misere-open']) {
            $s['open'] = true;
        }
        $ids = Seats::ids($g->setup);
        $order = PreferansSeats::order($ids, $s['dealer'], $s['contract'], $s['log']);
        if (count($s['trick']) < count($order)) {
            $s['turn'] = $order[count($s['trick'])];
            self::actor($g);

            return;
        }
        $cards = array_map($g->table->code(...), $s['trick']);
        $winner = Tricks::winner($cards, self::forced($g), Contracts::trump($s['contract']));
        $s['log'][] = ['cards' => $cards, 'winner' => $winner];
        ++$s['tricks'][$winner];
        $g->table->moveAll('trick', 'won-' . $winner);
        $s['trick'] = [];
        if (count($s['log']) === 10) {
            self::finish($g, 'played');

            return;
        }
        self::lead($g);
    }

    public static function finish(PreferansGame $g, string $resolution): void
    {
        $s = &$g->state;
        $record = PreferansRecord::current($g, $resolution);
        $s['ledger'] = PreferansScore::apply($s['ledger'], $record, Seats::ids($g->setup), $g->setup->options, $s['leningrad']);
        $s['history'][] = $record;
        $s['phase'] = $s['hand'] === $g->setup->options['hands'] || array_sum($s['ledger']['pool']) >= count($g->setup->players) * $g->setup->options['pool'] ? 'finished' : 'between';
    }

    public static function auction(PreferansGame $g): array
    {
        $bidders = PreferansSeats::bidders(Seats::ids($g->setup), $g->state['dealer']);

        return Auction::read($g->state['bids'], $bidders, $bidders[0], self::minimum($g));
    }

    public static function minimum(PreferansGame $g): int
    {
        return $g->state['auction_min'];
    }

    public static function defenders(PreferansGame $g): array
    {
        $bidders = PreferansSeats::bidders(Seats::ids($g->setup), $g->state['dealer']);

        return array_slice(Seats::after($bidders, $g->state['declarer']), 0, -1);
    }

    public static function whisters(PreferansGame $g): array
    {
        return $g->state['declarer'] === '' ? [] : array_values(array_filter(self::defenders($g), static fn (string $id): bool => $g->state['whists'][$id] === 'whist'));
    }

    public static function forced(PreferansGame $g): string
    {
        return count($g->setup->players) !== 2 && $g->state['contract'] === 'raspasy' && count($g->state['log']) < 2
            ? Cards::suit($g->state['kitty'][count($g->state['log'])]) : '';
    }

    private static function lead(PreferansGame $g): void
    {
        $s = &$g->state;
        $ids = Seats::ids($g->setup);
        $order = PreferansSeats::order($ids, $s['dealer'], $s['contract'], $s['log']);
        if (count($order) === 4) {
            $card = $g->table->ids('kitty')[0];
            $s['trick'][$s['dealer']] = $card;
            $g->table->move($card, 'kitty', 'trick');
        }
        $s['turn'] = $order[count($s['trick'])];
        self::actor($g);
    }

    private static function actor(PreferansGame $g): void
    {
        $g->state['actor'] = PreferansSeats::actor(Seats::ids($g->setup), $g->state);
    }
}
