<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\Preferans;

use P5ych0\CardGames\Games\Common\Cards;
use P5ych0\CardGames\Games\Common\Seats;

final class PreferansPlay
{
    public static function deal(PreferansGame $g, bool $next): void
    {
        $ids = Seats::ids($g->setup);
        $s = &$g->state;
        if ($next) {
            ++$s['hand'];
            $s['dealer'] = Seats::next($ids, $s['dealer'], $ids);
            $g->table->reset($g->services->random);
        }
        $s['first'] = Seats::next($ids, $s['dealer'], $ids);
        $s['auction_min'] = $g->setup->options['exit-seven'] && $s['ledger']['raspasy_streak'] > 0 ? Contracts::index('7S') : 0;
        $s['actor'] = $s['turn'] = $s['first'];
        $s['phase'] = 'auction';
        $s['bids'] = $s['trick'] = $s['log'] = $s['kitty'] = $s['votes'] = [];
        $s['whists'] = array_fill_keys($ids, '');
        $s['tricks'] = array_fill_keys($ids, 0);
        $s['contract'] = $s['declarer'] = $s['half_whister'] = $s['excluded'] = '';
        $s['open'] = $s['ended_early'] = false;
        $order = Seats::after($ids, $s['dealer']);
        for ($round = 0; $round < 5; ++$round) {
            foreach ($order as $id) {
                $g->table->draw(Seats::hand($id), 2);
            }
            if ($round === 0) {
                $g->table->draw('kitty', 2);
            }
        }
    }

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
            self::begin($g, $g->setup->options['misere-open'] && $s['first'] !== $s['declarer']);
        } else {
            $s['phase'] = 'whist';
            $s['actor'] = self::defenders($g)[0];
        }
    }

    public static function whist(PreferansGame $g, string $actor, string $choice): void
    {
        $s = &$g->state;
        $defenders = self::defenders($g);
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
        $g->state['turn'] = $g->state['first'];
        self::actor($g);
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
        if (count($s['trick']) < 3) {
            $s['turn'] = Seats::next($ids, $s['turn'], $ids);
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
        $s['turn'] = $s['contract'] === 'raspasy' && count($s['log']) <= 2 ? $s['first'] : $winner;
        self::actor($g);
    }

    public static function finish(PreferansGame $g, string $resolution): void
    {
        $s = &$g->state;
        $record = PreferansRecord::current($g, $resolution);
        $s['ledger'] = PreferansScore::apply($s['ledger'], $record, Seats::ids($g->setup), $g->setup->options, $s['leningrad']);
        $s['history'][] = $record;
        $s['phase'] = $s['hand'] === $g->setup->options['hands'] || array_sum($s['ledger']['pool']) >= 3 * $g->setup->options['pool'] ? 'finished' : 'between';
    }

    public static function auction(PreferansGame $g): array
    {
        return Auction::read($g->state['bids'], Seats::ids($g->setup), $g->state['first'], self::minimum($g));
    }

    public static function minimum(PreferansGame $g): int
    {
        return $g->state['auction_min'];
    }

    public static function defenders(PreferansGame $g): array
    {
        return array_slice(Seats::after(Seats::ids($g->setup), $g->state['declarer']), 0, 2);
    }

    public static function whisters(PreferansGame $g): array
    {
        return $g->state['declarer'] === '' ? [] : array_values(array_filter(self::defenders($g), static fn (string $id): bool => $g->state['whists'][$id] === 'whist'));
    }

    public static function forced(PreferansGame $g): string
    {
        return $g->state['contract'] === 'raspasy' && count($g->state['log']) < 2
            ? Cards::suit($g->state['kitty'][count($g->state['log'])]) : '';
    }

    private static function actor(PreferansGame $g): void
    {
        $whisters = self::whisters($g);
        $g->state['actor'] = $g->state['open'] && count($whisters) === 1 && $g->state['turn'] !== $g->state['declarer']
            ? $whisters[0] : $g->state['turn'];
    }
}
