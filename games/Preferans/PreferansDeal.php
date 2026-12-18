<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\Preferans;

use Closure;
use P5ych0\CardDeck\Shufflers\ShuffleStrategy;
use P5ych0\CardGames\Games\Common\Seats;
use P5ych0\CardGames\Runtime\RandomStream;
use P5ych0\CardGames\Runtime\StreamShuffle;

final class PreferansDeal
{
    /** The trusted factory must use its arguments, never an external mutable deal counter. */
    public static function shuffler(?Closure $factory, int $hand, RandomStream $random): ShuffleStrategy
    {
        return $factory === null ? new StreamShuffle($random) : $factory($hand, $random);
    }

    public static function prepare(PreferansGame $g, bool $next): void
    {
        $ids = Seats::ids($g->setup);
        $s = &$g->state;
        if ($next) {
            ++$s['hand'];
            $g->table->reset(self::shuffler($g->shuffleFactory, $s['hand'], $g->services->random));
        }
        $s['dealer'] = PreferansSeats::dealer($ids, $s['hand']);
        $s['first'] = PreferansSeats::hands($ids, $s['dealer'])[0];
        $s['auction_min'] = $g->setup->options['exit-seven'] && $s['ledger']['raspasy_streak'] > 0 ? Contracts::index('7S') : 0;
        $s['actor'] = PreferansSeats::cutter($ids, $s['dealer']);
        $s['turn'] = $s['first'];
        $s['phase'] = 'cut';
        $s['cut'] = 0;
        $s['deal_order'] = $s['bids'] = $s['trick'] = $s['log'] = $s['kitty'] = $s['votes'] = [];
        $s['whists'] = array_fill_keys(PreferansSeats::slots($ids), '');
        $s['tricks'] = array_fill_keys(PreferansSeats::slots($ids), 0);
        $s['contract'] = $s['declarer'] = $s['half_whister'] = $s['excluded'] = '';
        $s['open'] = $s['ended_early'] = false;
    }

    public static function cut(PreferansGame $g, int $count): void
    {
        $g->table->deck->cutAt($count);
        $g->state['cut'] = $count;
        $g->state['phase'] = 'deal';
        $g->state['actor'] = $g->state['dealer'];
    }

    public static function give(PreferansGame $g): void
    {
        $s = &$g->state;
        $ids = Seats::ids($g->setup);
        $s['deal_order'] = array_reverse(array_map($g->table->code(...), array_column($g->table->deck->stock(), 'id')));
        foreach (self::packets(PreferansSeats::hands($ids, $s['dealer'])) as $zone) {
            $g->table->draw($zone, 2);
        }
        $s['phase'] = 'auction';
        $s['actor'] = PreferansSeats::bidders($ids, $s['dealer'])[0];
    }

    public static function packets(array $hands): array
    {
        $packets = [];
        for ($round = 0; $round < 5; ++$round) {
            foreach ($hands as $id) {
                $packets[] = Seats::hand($id);
            }
            if ($round === 0) {
                $packets[] = 'kitty';
            }
        }

        return $packets;
    }
}
