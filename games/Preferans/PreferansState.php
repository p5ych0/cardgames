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

        return ['leningrad' => $leningrad, 'phase' => 'cut', 'hand' => 1, 'dealer' => $ids[count($ids) - 1], 'first' => $ids[0], 'cut' => 0, 'deal_order' => [],
            'actor' => $ids[0], 'turn' => $ids[0], 'auction_min' => 0, 'bids' => [], 'trick' => [], 'log' => [], 'kitty' => [], 'votes' => [],
            'whists' => array_fill_keys(PreferansSeats::slots($ids), ''), 'tricks' => array_fill_keys(PreferansSeats::slots($ids), 0), 'contract' => '', 'declarer' => '',
            'half_whister' => '', 'excluded' => '', 'open' => false, 'ended_early' => false,
            'ledger' => PreferansScore::initial($ids), 'history' => []];
    }

    public static function validate(PreferansGame $g, bool $leningrad): void
    {
        $s = $g->state;
        $ids = Seats::ids($g->setup);
        State::shape($s, self::initial($g->setup, $leningrad));
        State::require($s['leningrad'] === $leningrad && in_array($s['phase'], ['cut', 'deal', 'auction', 'declare', 'whist', 'mode', 'half', 'play', 'between', 'finished'], true));
        State::integer($s['hand'], 1, $g->setup->options['hands']);
        $slots = PreferansSeats::slots($ids);
        State::require(in_array($s['actor'], $ids, true) && in_array($s['turn'], $slots, true));
        State::require($s['dealer'] === PreferansSeats::dealer($ids, $s['hand']));
        State::require($s['first'] === PreferansSeats::hands($ids, $s['dealer'])[0]);
        State::subset($s['votes'], $ids);
        Validate::keys($s['whists'], $slots);
        foreach ($s['whists'] as $whist) {
            State::require(in_array($whist, ['', 'pass', 'whist', 'half'], true));
        }
        State::integers($s['tricks'], $slots, 0, 10);
        foreach (array_diff($slots, PreferansSeats::bidders($ids, $s['dealer'])) as $id) {
            State::require($s['whists'][$id] === '');
        }
        State::require($g->table->deck->discarded() === []);
        $boundary = in_array($s['phase'], ['between', 'finished'], true);
        State::require(array_is_list($s['history']) && count($s['history']) === $s['hand'] - (int) !$boundary);
        $ledger = PreferansScore::initial($ids);
        $prior = $ledger;
        foreach ($s['history'] as $index => $record) {
            State::require(is_array($record));
            $minimum = $g->setup->options['exit-seven'] && $ledger['raspasy_streak'] > 0 ? Contracts::index('7S') : 0;
            PreferansRecord::validate($record, $ids, $minimum);
            State::require($record['dealer'] === PreferansSeats::dealer($ids, $index + 1));
            $prior = $ledger;
            $ledger = PreferansScore::apply($ledger, $record, $ids, $g->setup->options, $leningrad);
        }
        State::require($s['ledger'] === $ledger);
        if (!$boundary) {
            State::require(array_sum($ledger['pool']) < count($ids) * $g->setup->options['pool']);
        }
        $before = $boundary ? $prior : $ledger;
        $minimum = $g->setup->options['exit-seven'] && $before['raspasy_streak'] > 0 ? Contracts::index('7S') : 0;
        State::require($s['auction_min'] === $minimum);
        if (in_array($s['phase'], ['cut', 'deal'], true)) {
            self::pending($g, $ids);

            return;
        }
        State::require($g->table->deck->isEmpty());
        State::integer($s['cut'], 4, 28);
        $auction = PreferansPlay::auction($g);
        if ($s['phase'] === 'auction') {
            State::require(!$auction['complete'] && $s['actor'] === $auction['actor'] && $s['declarer'] === '' && $s['contract'] === '' && $s['kitty'] === []);
        } else {
            State::require($auction['complete'] && $s['declarer'] === $auction['leader']);
        }
        if (in_array($s['phase'], ['auction', 'declare'], true)) {
            State::require($s['log'] === [] && $s['trick'] === [] && array_sum($s['tricks']) === 0 && $g->table->ids('discard') === []);
            State::require(!$s['open'] && array_filter($s['whists']) === [] && $s['half_whister'] === '' && $s['excluded'] === '');
            PreferansCards::beforePlay($g, $ids);
            if ($s['phase'] === 'declare') {
                State::require($s['contract'] === '' && $s['actor'] === $s['declarer']);
            }
        } else {
            $record = PreferansRecord::current($g, $boundary ? $s['history'][array_key_last($s['history'])]['resolution'] : 'running');
            if ($boundary) {
                State::require($s['trick'] === [] && $record === $s['history'][array_key_last($s['history'])]);
            } else {
                foreach ($s['trick'] as $id => $card) {
                    State::require(in_array($id, $slots, true) && is_int($card));
                    if (!(count($ids) === 4 && $id === $s['dealer'])) {
                        $record['remaining'][$id][] = $g->table->code($card);
                    }
                }
                PreferansRecord::validate($record, $ids, $minimum, true);
            }
            $kitty = $s['contract'] === 'raspasy' ? $s['kitty'] : [];
            if (count($ids) === 4 && $s['contract'] === 'raspasy') {
                $kitty = array_slice($kitty, min(2, count($s['log']) + (int) isset($s['trick'][$s['dealer']])));
            }
            State::require($g->table->codes('kitty') === $kitty);
            if ($s['phase'] === 'play') {
                self::play($g, $record);
            } elseif (!$boundary) {
                State::require($s['log'] === [] && $s['trick'] === [] && Contracts::level($s['contract']) >= 6);
                $defenders = PreferansPlay::defenders($g);
                State::require(in_array($s['actor'], $defenders, true));
                if ($s['phase'] === 'mode') {
                    State::require(count($ids) !== 2);
                    State::require(PreferansPlay::whisters($g) === [$s['actor']]);
                } elseif ($s['phase'] === 'half') {
                    State::require(count($ids) !== 2);
                    State::require(Contracts::quota($s['contract']) >= 2 && $s['half_whister'] !== ''
                        && $s['whists'][$s['half_whister']] === 'half' && $s['actor'] !== $s['half_whister']);
                } else {
                    State::require($s['whists'][$s['actor']] === '' && ($s['actor'] === $defenders[0] || $s['whists'][$defenders[0]] !== ''));
                }
            }
        }
        State::require($g->table->ids('trick') === array_values($s['trick']));
        foreach ($slots as $id) {
            $won = [];
            foreach ($s['log'] as $trick) {
                if ($trick['winner'] === $id) {
                    $won = [...$won, ...array_values($trick['cards'])];
                }
            }
            State::require($g->table->codes('won-' . $id) === $won);
        }
        $naturalEnd = $s['hand'] === $g->setup->options['hands'] || array_sum($ledger['pool']) >= count($ids) * $g->setup->options['pool'];
        if ($s['ended_early']) {
            State::require($s['phase'] === 'finished' && count($s['votes']) === count($ids));
        }
        if ($boundary) {
            State::require(($s['phase'] === 'finished') === ($naturalEnd || $s['ended_early']));
        } else {
            State::require($s['votes'] === [] && !$s['ended_early']);
        }
    }

    private static function pending(PreferansGame $g, array $ids): void
    {
        $s = $g->state;
        State::require(count($g->table->deck) === 32 && $g->table->deck->inPlay() === []);
        State::require($s['turn'] === $s['first'] && !$s['open'] && !$s['ended_early']);
        foreach (['deal_order', 'bids', 'trick', 'log', 'kitty', 'votes'] as $key) {
            State::require($s[$key] === []);
        }
        foreach (['contract', 'declarer', 'half_whister', 'excluded'] as $key) {
            State::require($s[$key] === '');
        }
        State::require(array_sum($s['tricks']) === 0 && array_filter($s['whists']) === []);
        if ($s['phase'] === 'cut') {
            State::require($s['cut'] === 0 && $s['actor'] === PreferansSeats::cutter($ids, $s['dealer']));
        } else {
            State::integer($s['cut'], 4, 28);
            State::require($s['actor'] === $s['dealer']);
        }
    }

    private static function play(PreferansGame $g, array $record): void
    {
        $s = $g->state;
        $ids = Seats::ids($g->setup);
        State::require(count($s['log']) < 10);
        $order = PreferansSeats::order($ids, $s['dealer'], $s['contract'], $s['log']);
        State::require(count($s['trick']) < count($order));
        State::require(array_keys($s['trick']) === array_slice($order, 0, count($s['trick'])) && $s['turn'] === $order[count($s['trick'])]);
        State::require(count($order) !== 4 || $s['trick'] !== []);
        $played = [];
        foreach ($s['trick'] as $id => $card) {
            $code = $g->table->code($card);
            if (count($order) === 4 && $id === $s['dealer']) {
                State::require($code === $s['kitty'][count($s['log'])]);
            } else {
                State::require(in_array($code, Tricks::legal($record['remaining'][$id], $played, PreferansPlay::forced($g), Contracts::trump($s['contract'])), true));
            }
            $played[$id] = $code;
        }
        $whisters = PreferansPlay::whisters($g);
        if (in_array($s['contract'], ['misere', 'raspasy'], true)) {
            State::require(array_filter($s['whists']) === [] && $s['half_whister'] === '' && $s['excluded'] === '');
        }
        if ($s['contract'] === 'misere') {
            $shouldOpen = count($ids) === 2 || ($g->setup->options['misere-open'] && ($s['first'] !== $s['declarer'] || $s['log'] !== [] || $s['trick'] !== []));
            State::require($s['open'] === $shouldOpen && $whisters === []);
        } elseif ($s['open']) {
            State::require(count($whisters) === 1 && $s['contract'] !== 'raspasy');
        } elseif (count($ids) === 2) {
            State::require($s['contract'] === 'raspasy');
        }
        State::require($s['actor'] === PreferansSeats::actor($ids, $s));
    }
}
