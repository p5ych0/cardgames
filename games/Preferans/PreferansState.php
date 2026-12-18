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

        return ['leningrad' => $leningrad, 'phase' => 'auction', 'hand' => 1, 'dealer' => $ids[2], 'first' => $ids[0],
            'actor' => $ids[0], 'turn' => $ids[0], 'auction_min' => 0, 'bids' => [], 'trick' => [], 'log' => [], 'kitty' => [], 'votes' => [],
            'whists' => array_fill_keys($ids, ''), 'tricks' => array_fill_keys($ids, 0), 'contract' => '', 'declarer' => '',
            'half_whister' => '', 'excluded' => '', 'open' => false, 'ended_early' => false,
            'ledger' => PreferansScore::initial($ids), 'history' => []];
    }

    public static function validate(PreferansGame $g, bool $leningrad): void
    {
        $s = $g->state;
        $ids = Seats::ids($g->setup);
        State::shape($s, self::initial($g->setup, $leningrad));
        State::require($s['leningrad'] === $leningrad && in_array($s['phase'], ['auction', 'declare', 'whist', 'mode', 'half', 'play', 'between', 'finished'], true));
        State::integer($s['hand'], 1, $g->setup->options['hands']);
        foreach (['actor', 'dealer', 'first', 'turn'] as $key) {
            State::require(in_array($s[$key], $ids, true));
        }
        State::require($s['first'] === Seats::next($ids, $s['dealer'], $ids));
        State::subset($s['votes'], $ids);
        Validate::keys($s['whists'], $ids);
        foreach ($s['whists'] as $whist) {
            State::require(in_array($whist, ['', 'pass', 'whist', 'half'], true));
        }
        State::integers($s['tricks'], $ids, 0, 10);
        State::require($g->table->deck->isEmpty() && $g->table->deck->discarded() === []);
        $boundary = in_array($s['phase'], ['between', 'finished'], true);
        State::require(array_is_list($s['history']) && count($s['history']) === $s['hand'] - (int) !$boundary);
        $ledger = PreferansScore::initial($ids);
        $prior = $ledger;
        foreach ($s['history'] as $index => $record) {
            State::require(is_array($record));
            $minimum = $g->setup->options['exit-seven'] && $ledger['raspasy_streak'] > 0 ? Contracts::index('7S') : 0;
            PreferansRecord::validate($record, $ids, $minimum);
            State::require($record['first'] === $ids[$index % 3]);
            $prior = $ledger;
            $ledger = PreferansScore::apply($ledger, $record, $ids, $g->setup->options, $leningrad);
        }
        State::require($s['ledger'] === $ledger && $s['first'] === $ids[($s['hand'] - 1) % 3]);
        $before = $boundary ? $prior : $ledger;
        $minimum = $g->setup->options['exit-seven'] && $before['raspasy_streak'] > 0 ? Contracts::index('7S') : 0;
        State::require($s['auction_min'] === $minimum);
        $auction = PreferansPlay::auction($g);
        if ($s['phase'] === 'auction') {
            State::require(!$auction['complete'] && $s['actor'] === $auction['actor'] && $s['declarer'] === '' && $s['contract'] === '' && $s['kitty'] === []);
        } else {
            State::require($auction['complete'] && $s['declarer'] === $auction['leader']);
        }
        if (in_array($s['phase'], ['auction', 'declare'], true)) {
            State::require($s['log'] === [] && $s['trick'] === [] && array_sum($s['tricks']) === 0 && $g->table->ids('discard') === []);
            foreach ($ids as $id) {
                State::require(count($g->table->ids(Seats::hand($id))) === ($s['phase'] === 'declare' && $id === $s['declarer'] ? 12 : 10));
            }
            State::require(count($g->table->ids('kitty')) === ($s['phase'] === 'auction' ? 2 : 0));
            if ($s['phase'] === 'declare') {
                State::require($s['contract'] === '' && $s['actor'] === $s['declarer'] && count($s['kitty']) === 2
                    && array_diff($s['kitty'], $g->table->codes(Seats::hand($s['declarer']))) === []);
            }
        } else {
            $record = PreferansRecord::current($g, $boundary ? $s['history'][array_key_last($s['history'])]['resolution'] : 'running');
            if ($boundary) {
                State::require($s['trick'] === [] && $record === $s['history'][array_key_last($s['history'])]);
            } else {
                foreach ($s['trick'] as $id => $card) {
                    State::require(in_array($id, $ids, true) && is_int($card));
                    $record['remaining'][$id][] = $g->table->code($card);
                }
                PreferansRecord::validate($record, $ids, $minimum, true);
            }
            State::require($g->table->codes('kitty') === ($s['contract'] === 'raspasy' ? $s['kitty'] : []));
            if ($s['phase'] === 'play') {
                self::play($g, $record);
            } elseif (!$boundary) {
                State::require($s['log'] === [] && $s['trick'] === [] && Contracts::level($s['contract']) >= 6);
                $defenders = PreferansPlay::defenders($g);
                State::require(in_array($s['actor'], $defenders, true));
                if ($s['phase'] === 'mode') {
                    State::require(PreferansPlay::whisters($g) === [$s['actor']]);
                } elseif ($s['phase'] === 'half') {
                    State::require(Contracts::quota($s['contract']) >= 2 && $s['half_whister'] !== ''
                        && $s['whists'][$s['half_whister']] === 'half' && $s['actor'] !== $s['half_whister']);
                } else {
                    State::require($s['whists'][$s['actor']] === '' && ($s['actor'] === $defenders[0] || $s['whists'][$defenders[0]] !== ''));
                }
            }
        }
        State::require($g->table->ids('trick') === array_values($s['trick']));
        foreach ($ids as $id) {
            $won = [];
            foreach ($s['log'] as $trick) {
                if ($trick['winner'] === $id) {
                    $won = [...$won, ...array_values($trick['cards'])];
                }
            }
            State::require($g->table->codes('won-' . $id) === $won);
        }
        $naturalEnd = $s['hand'] === $g->setup->options['hands'] || array_sum($ledger['pool']) >= 3 * $g->setup->options['pool'];
        if ($s['ended_early']) {
            State::require($s['phase'] === 'finished' && count($s['votes']) === 3);
        }
        if ($boundary) {
            State::require(($s['phase'] === 'finished') === ($naturalEnd || $s['ended_early']));
        } else {
            State::require($s['votes'] === [] && !$s['ended_early']);
        }
    }

    private static function play(PreferansGame $g, array $record): void
    {
        $s = $g->state;
        $ids = Seats::ids($g->setup);
        State::require(count($s['log']) < 10 && count($s['trick']) < 3);
        $leader = $s['log'] === [] || ($s['contract'] === 'raspasy' && count($s['log']) <= 2) ? $s['first'] : $s['log'][array_key_last($s['log'])]['winner'];
        $order = [$leader, ...array_slice(Seats::after($ids, $leader), 0, -1)];
        State::require(array_keys($s['trick']) === array_slice($order, 0, count($s['trick'])) && $s['turn'] === $order[count($s['trick'])]);
        $played = [];
        foreach ($s['trick'] as $id => $card) {
            $code = $g->table->code($card);
            State::require(in_array($code, Tricks::legal($record['remaining'][$id], $played, PreferansPlay::forced($g), Contracts::trump($s['contract'])), true));
            $played[$id] = $code;
        }
        $whisters = PreferansPlay::whisters($g);
        if ($s['contract'] === 'misere') {
            $shouldOpen = $g->setup->options['misere-open'] && ($s['first'] !== $s['declarer'] || $s['log'] !== [] || $s['trick'] !== []);
            State::require($s['open'] === $shouldOpen && $whisters === []);
        } elseif ($s['open']) {
            State::require(count($whisters) === 1 && $s['contract'] !== 'raspasy');
        }
        $actor = $s['open'] && count($whisters) === 1 && $s['turn'] !== $s['declarer'] ? $whisters[0] : $s['turn'];
        State::require($s['actor'] === $actor);
    }
}
