<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\TwentyOne;

use P5ych0\CardGames\Games\Common\Cards;
use P5ych0\CardGames\Games\Common\DealFlow;
use P5ych0\CardGames\Games\Common\State;
use P5ych0\CardGames\Support\Validate;

/** Owns one round's shoe transition; no process-wide cache or random source. */
final readonly class BankingShoe
{
    public function __construct(private TwentyOneGame $game)
    {
    }

    public function prepare(bool $next): bool
    {
        $game = $this->game;
        if ($next && !$this->needsShuffle(array_column($game->table->deck->stock(), 'id'))) {
            foreach (array_keys($game->table->snapshot()['zones']) as $zone) {
                $game->table->discard($zone);
            }

            return true;
        }
        [$seat, $cutter, $automatic] = (new BankingDeal($game))->policy(true);

        return (new DealFlow($game))->prepare($seat, $cutter, 1, $automatic);
    }

    public function needsShuffle(array $remaining): bool
    {
        $game = $this->game;
        if (!$game->state['blackjack'] || !$game->setup->options['continuous-shoe']) {
            return true;
        }
        $size = 52 * $game->setup->options['decks'];
        $cut = intdiv($size * $game->setup->options['penetration'], 100);
        if ($size - count($remaining) >= $cut) {
            return true;
        }
        // Each completed hand consumes at most 31 low-ace points, including its bust card.
        $points = array_sum(array_map(fn (int $id): int => self::lowValue($game->table->code($id)), $remaining));
        $hands = count($game->setup->players) * $game->setup->options['max-split-hands'] + 1;

        return $points <= 31 * $hands;
    }

    private static function lowValue(string $card): int
    {
        $rank = Cards::rank($card);

        return $rank === 14 ? 1 : min(10, $rank);
    }

    public function validate(array $current): void
    {
        $game = $this->game;
        $records = $game->state['history'];
        $boundary = in_array($game->state['phase'], ['between', 'finished'], true);
        if (!$boundary) {
            $records[] = $current;
        }
        $all = array_keys($game->table->snapshot()['deck']['cards']);
        $used = [];
        $shoe = 0;
        foreach ($records as $index => $record) {
            $remaining = array_values(array_diff($all, $used));
            if ($index === 0 || $this->needsShuffle($remaining)) {
                ++$shoe;
                $used = [];
            }
            State::require($record['shoe'] === $shoe);
            $physical = $this->physical($record);
            State::require(array_intersect($used, $physical) === []);
            $discarded = $used;
            $used = [...$used, ...$physical];
        }
        State::require(count($game->dealer->snapshot()['rounds']) === $shoe);
        $actual = array_column($game->table->deck->discarded(), 'id');
        sort($actual);
        sort($discarded);
        State::require($actual === $discarded);
    }

    private function physical(array $record): array
    {
        $table = $this->game->table;
        Validate::keys($record['physical'], array_keys($table->snapshot()['zones']));
        $expected = array_fill_keys(array_keys($record['physical']), []);
        $expected['dealer'] = $record['dealer'];
        foreach ($record['hands'] as $hands) {
            foreach ($hands as $hand) {
                $expected[$hand['zone']] = $hand['cards'];
            }
        }
        $catalog = $table->snapshot()['deck']['cards'];
        $seen = [];
        foreach ($record['physical'] as $zone => $ids) {
            State::require(is_array($ids) && array_is_list($ids));
            $codes = [];
            foreach ($ids as $id) {
                State::require(is_int($id) && isset($catalog[$id]) && !in_array($id, $seen, true));
                $codes[] = $catalog[$id]['code'];
                $seen[] = $id;
            }
            State::require($codes === $expected[$zone]);
        }

        return $seen;
    }
}
