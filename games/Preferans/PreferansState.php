<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\Preferans;

use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Games\Common\Seats;
use P5ych0\CardGames\Games\Common\State;
use P5ych0\CardGames\Support\Validate;

final class PreferansState
{
    public static function initial(GameSetup $setup, bool $leningrad): array
    {
        $ids = Seats::ids($setup);

        return ['leningrad' => $leningrad, 'phase' => 'shuffle', 'hand' => 1, 'dealer' => $ids[count($ids) - 1], 'first' => $ids[0], 'cut' => 0, 'deal_order' => [],
            'shuffle_type' => '', 'shuffle_choices' => array_fill_keys($ids, ''),
            'actor' => $ids[0], 'turn' => $ids[0], 'auction_min' => 0, 'bids' => [], 'trick' => [], 'log' => [], 'kitty' => [], 'votes' => [],
            'whists' => array_fill_keys(PreferansSeats::slots($ids), ''), 'tricks' => array_fill_keys(PreferansSeats::slots($ids), 0), 'contract' => '', 'declarer' => '',
            'dealer_hand' => '', 'dealer_offer' => '', 'half_whister' => '', 'excluded' => '', 'open' => false, 'ended_early' => false,
            'ledger' => PreferansScore::initial($ids), 'history' => []];
    }

    public static function validate(PreferansGame $game, bool $leningrad): void
    {
        $state = $game->state;
        $ids = Seats::ids($game->setup);
        State::shape($state, self::initial($game->setup, $leningrad));
        self::positions($game, $ids, $leningrad);
        (new PreferansDealerWhist($game))->validate();
        $boundary = in_array($state['phase'], ['between', 'finished'], true);
        [$ledger, $prior] = self::history($game, $ids, $boundary);
        State::require($state['ledger'] === $ledger);
        if (!$boundary) {
            State::require(array_sum($ledger['pool']) < count($ids) * $game->setup->options['pool']);
        }
        PreferansShuffleState::validate($game, $ids);
        $before = $boundary ? $prior : $ledger;
        $minimum = $game->setup->options['exit-seven'] && $before['raspasy_streak'] > 0 ? Contracts::index('7S') : 0;
        State::require($state['auction_min'] === $minimum);
        if (in_array($state['phase'], ['shuffle', 'cut', 'deal'], true)) {
            self::pending($game, $ids);

            return;
        }
        self::round($game, $ids, $boundary);
        self::piles($game, $ids);
        self::boundary($game, $ids, $boundary);
    }

    private static function positions(PreferansGame $game, array $ids, bool $leningrad): void
    {
        $state = $game->state;
        $phases = ['shuffle', 'cut', 'deal', 'auction', 'declare', 'whist', 'mode', 'half', 'dealer-offer', 'dealer-decision', 'play', 'between', 'finished'];
        State::require($state['leningrad'] === $leningrad && in_array($state['phase'], $phases, true));
        State::integer($state['hand'], 1, $game->setup->options['hands']);
        $slots = PreferansSeats::slots($ids);
        State::require(in_array($state['actor'], $ids, true) && in_array($state['turn'], $slots, true));
        State::require($state['dealer'] === PreferansSeats::dealer($ids, $state['hand']));
        State::require($state['first'] === PreferansSeats::hands($ids, $state['dealer'])[0]);
        State::subset($state['votes'], $ids);
        Validate::keys($state['whists'], $slots);
        foreach ($state['whists'] as $whist) {
            State::require(in_array($whist, ['', 'pass', 'whist', 'half'], true));
        }
        State::integers($state['tricks'], $slots, 0, 10);
        foreach (array_diff($slots, PreferansSeats::bidders($ids, $state['dealer'])) as $id) {
            State::require($state['whists'][$id] === '' || (count($ids) === 4 && $state['dealer_offer'] !== ''));
        }
        State::require($game->table->discardedIds() === []);
    }

    private static function history(PreferansGame $game, array $ids, bool $boundary): array
    {
        $state = $game->state;
        State::require(array_is_list($state['history']) && count($state['history']) === $state['hand'] - (int) !$boundary);
        $input = [$ids, $game->setup->options, $state['leningrad'], $state['history']];

        return $game->services->validation->remember('preferans-history', $input, static fn (): array => self::replayHistory($game, $ids));
    }

    private static function replayHistory(PreferansGame $game, array $ids): array
    {
        $state = $game->state;
        $ledger = PreferansScore::initial($ids);
        $prior = $ledger;
        foreach ($state['history'] as $index => $record) {
            State::require(is_array($record));
            $minimum = $game->setup->options['exit-seven'] && $ledger['raspasy_streak'] > 0 ? Contracts::index('7S') : 0;
            PreferansRecord::validate($record, $ids, $minimum);
            State::require($record['dealer'] === PreferansSeats::dealer($ids, $index + 1));
            $prior = $ledger;
            $ledger = PreferansScore::apply($ledger, $record, $ids, $game->setup->options, $state['leningrad']);
        }

        return [$ledger, $prior];
    }

    private static function round(PreferansGame $game, array $ids, bool $boundary): void
    {
        $state = $game->state;
        State::require($game->table->isEmpty());
        State::integer($state['cut'], 4, 28);
        $auction = (new PreferansPlay($game))->auction();
        if ($state['phase'] === 'auction') {
            State::require(!$auction['complete'] && $state['actor'] === $auction['actor'] && $state['declarer'] === '' && $state['contract'] === '' && $state['kitty'] === []);
        } else {
            State::require($auction['complete'] && $state['declarer'] === $auction['leader']);
        }
        if (in_array($state['phase'], ['auction', 'declare'], true)) {
            State::require($state['log'] === [] && $state['trick'] === [] && array_sum($state['tricks']) === 0 && $game->table->ids('discard') === []);
            State::require(!$state['open'] && array_filter($state['whists']) === [] && $state['half_whister'] === '' && $state['excluded'] === '');
            PreferansCards::beforePlay($game, $ids);
            if ($state['phase'] === 'declare') {
                State::require($state['contract'] === '' && $state['actor'] === $state['declarer']);
            }
            return;
        }
        $record = self::currentRecord($game, $ids, $boundary);
        self::kitty($game, $ids);
        if ($state['phase'] === 'play') {
            self::play($game, $record);
        } elseif (!$boundary) {
            self::defence($game, $ids);
        }
    }

    private static function currentRecord(PreferansGame $game, array $ids, bool $boundary): array
    {
        $state = $game->state;
        $slots = PreferansSeats::slots($ids);
        $record = PreferansRecord::current($game, $boundary ? $state['history'][array_key_last($state['history'])]['resolution'] : 'running');
        if ($boundary) {
            State::require($state['trick'] === [] && $record === $state['history'][array_key_last($state['history'])]);
        } else {
            foreach ($state['trick'] as $id => $card) {
                State::require(in_array($id, $slots, true) && is_int($card));
                if (!(count($ids) === 4 && $id === $state['dealer'])) {
                    $record['remaining'][$id][] = $game->table->code($card);
                }
            }
            PreferansRecord::validate($record, $ids, $state['auction_min'], true);
        }

        return $record;
    }

    private static function kitty(PreferansGame $game, array $ids): void
    {
        $state = $game->state;
        $kitty = $state['contract'] === 'raspasy' ? $state['kitty'] : [];
        if (count($ids) === 4 && $state['contract'] === 'raspasy') {
            $kitty = array_slice($kitty, min(2, count($state['log']) + (int) isset($state['trick'][$state['dealer']])));
        }
        State::require($game->table->codes('kitty') === $kitty);
    }

    private static function defence(PreferansGame $game, array $ids): void
    {
        $state = $game->state;
        State::require(!$state['open'] && $state['log'] === [] && $state['trick'] === [] && Contracts::level($state['contract']) >= 6);
        $defenders = (new PreferansPlay($game))->defenders();
        if (in_array($state['phase'], ['dealer-offer', 'dealer-decision'], true)) {
            return;
        }
        State::require(in_array($state['actor'], [...$defenders, ...($state['dealer_hand'] !== '' ? [$state['dealer']] : [])], true));
        if ($state['phase'] === 'mode') {
            State::require(count($ids) !== 2);
            State::require((new PreferansPlay($game))->whisters() === [$state['actor']]);
        } elseif ($state['phase'] === 'half') {
            State::require(count($ids) !== 2);
            State::require(Contracts::quota($state['contract']) >= 2 && $state['half_whister'] !== ''
                && $state['whists'][$state['half_whister']] === 'half' && $state['actor'] !== $state['half_whister']);
        } else {
            State::require($state['whists'][$state['actor']] === '' && ($state['actor'] === $defenders[0] || $state['whists'][$defenders[0]] !== ''));
        }
    }

    private static function piles(PreferansGame $game, array $ids): void
    {
        $state = $game->state;
        State::require($game->table->ids('trick') === array_values($state['trick']));
        foreach (PreferansSeats::slots($ids) as $id) {
            $won = [];
            foreach ($state['log'] as $trick) {
                if ($trick['winner'] === $id) {
                    $won = [...$won, ...array_values($trick['cards'])];
                }
            }
            State::require($game->table->codes('won-' . $id) === $won);
        }
    }

    private static function boundary(PreferansGame $game, array $ids, bool $boundary): void
    {
        $state = $game->state;
        $naturalEnd = $state['hand'] === $game->setup->options['hands']
            || array_sum($state['ledger']['pool']) >= count($ids) * $game->setup->options['pool'];
        if ($state['ended_early']) {
            State::require($state['phase'] === 'finished' && count($state['votes']) === count($ids));
        }
        if ($boundary) {
            State::require(($state['phase'] === 'finished') === ($naturalEnd || $state['ended_early']));
        } else {
            State::require($state['votes'] === [] && !$state['ended_early']);
        }
    }

    private static function pending(PreferansGame $game, array $ids): void
    {
        $state = $game->state;
        State::require($game->table->remaining() === 32 && $game->table->inPlayCount() === 0);
        State::require($state['turn'] === $state['first'] && !$state['open'] && !$state['ended_early']);
        foreach (['deal_order', 'bids', 'trick', 'log', 'kitty', 'votes'] as $key) {
            State::require($state[$key] === []);
        }
        foreach (['contract', 'declarer', 'half_whister', 'excluded', 'dealer_hand', 'dealer_offer'] as $key) {
            State::require($state[$key] === '');
        }
        State::require(array_sum($state['tricks']) === 0 && array_filter($state['whists']) === []);
        if ($state['phase'] === 'shuffle') {
            State::require($state['cut'] === 0 && $state['actor'] === $state['dealer']);
        } elseif ($state['phase'] === 'cut') {
            State::require($state['cut'] === 0 && $state['actor'] === PreferansSeats::cutter($ids, $state['dealer']));
        } else {
            State::integer($state['cut'], 4, 28);
            State::require($state['actor'] === $state['dealer']);
        }
    }

    private static function play(PreferansGame $game, array $record): void
    {
        $state = $game->state;
        $ids = Seats::ids($game->setup);
        State::require(count($state['log']) < 10);
        $order = PreferansSeats::order($ids, $state['dealer'], $state['contract'], $state['log']);
        State::require(count($state['trick']) < count($order));
        State::require(array_keys($state['trick']) === array_slice($order, 0, count($state['trick'])) && $state['turn'] === $order[count($state['trick'])]);
        State::require(count($order) !== 4 || $state['trick'] !== []);
        $played = [];
        foreach ($state['trick'] as $id => $card) {
            $code = $game->table->code($card);
            if (count($order) === 4 && $id === $state['dealer']) {
                State::require($code === $state['kitty'][count($state['log'])]);
            } else {
                State::require(in_array($code, Tricks::legal($record['remaining'][$id], $played, (new PreferansPlay($game))->forced(), Contracts::trump($state['contract'])), true));
            }
            $played[$id] = $code;
        }
        $whisters = (new PreferansPlay($game))->whisters();
        if (in_array($state['contract'], ['misere', 'raspasy'], true)) {
            State::require(array_filter($state['whists']) === [] && $state['half_whister'] === '' && $state['excluded'] === '');
        }
        if ($state['contract'] === 'misere') {
            $shouldOpen = count($ids) === 2 || ($game->setup->options['misere-open'] && ($state['first'] !== $state['declarer'] || $state['log'] !== [] || $state['trick'] !== []));
            State::require($state['open'] === $shouldOpen && $whisters === []);
        } elseif ($state['open']) {
            State::require(count($whisters) === 1 && $state['contract'] !== 'raspasy');
        } elseif (count($ids) === 2) {
            State::require($state['contract'] === 'raspasy');
        }
        State::require($state['actor'] === PreferansSeats::actor($ids, $state));
    }
}
