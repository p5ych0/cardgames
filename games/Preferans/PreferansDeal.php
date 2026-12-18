<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\Preferans;

use P5ych0\CardGames\Games\Common\Seats;

final readonly class PreferansDeal
{
    public function __construct(private PreferansGame $game)
    {
    }

    public function prepare(bool $next): void
    {
        $game = $this->game;
        $ids = Seats::ids($game->setup);
        $state = &$game->state;
        if ($next) {
            ++$state['hand'];
            $game->table->collect();
        }
        $state['dealer'] = PreferansSeats::dealer($ids, $state['hand']);
        $state['first'] = PreferansSeats::hands($ids, $state['dealer'])[0];
        $state['auction_min'] = $game->setup->options['exit-seven'] && $state['ledger']['raspasy_streak'] > 0 ? Contracts::index('7S') : 0;
        $state['actor'] = $state['dealer'];
        $state['turn'] = $state['first'];
        $state['phase'] = 'shuffle';
        $state['shuffle_type'] = '';
        $state['cut'] = 0;
        $state['deal_order'] = $state['bids'] = $state['trick'] = $state['log'] = $state['kitty'] = $state['votes'] = [];
        $state['whists'] = array_fill_keys(PreferansSeats::slots($ids), '');
        $state['tricks'] = array_fill_keys(PreferansSeats::slots($ids), 0);
        $state['contract'] = $state['declarer'] = $state['half_whister'] = $state['excluded'] = $state['dealer_hand'] = $state['dealer_offer'] = '';
        $state['open'] = $state['ended_early'] = false;
        $game->dealer->begin($state['dealer'], PreferansSeats::cutter($ids, $state['dealer']), 4, 28);
    }

    public function shuffle(string $type): void
    {
        $game = $this->game;
        $state = &$game->state;
        $game->dealer->shuffle($game->table->deck, $game->services->random, $state['dealer'], $type);
        $state['shuffle_choices'][$state['dealer']] = $type;
        $state['shuffle_type'] = $type;
        $state['phase'] = 'cut';
        $state['actor'] = PreferansSeats::cutter(Seats::ids($game->setup), $state['dealer']);
    }

    public function cut(int $count): void
    {
        $game = $this->game;
        $game->dealer->cut($game->table->deck, $game->state['actor'], $count);
        $game->state['cut'] = $count;
        $game->state['phase'] = 'deal';
        $game->state['actor'] = $game->state['dealer'];
    }

    public function give(): void
    {
        $game = $this->game;
        $state = &$game->state;
        $ids = Seats::ids($game->setup);
        $game->dealer->complete($state['dealer']);
        $state['deal_order'] = array_reverse(array_map($game->table->code(...), array_column($game->table->deck->stock(), 'id')));
        foreach (self::packets(PreferansSeats::hands($ids, $state['dealer'])) as $zone) {
            $game->table->draw($zone, 2);
        }
        $state['phase'] = 'auction';
        $state['actor'] = PreferansSeats::bidders($ids, $state['dealer'])[0];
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
