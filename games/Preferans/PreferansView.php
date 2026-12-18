<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\Preferans;

use P5ych0\CardGames\Game\GameResult;
use P5ych0\CardGames\Game\GameStatus;
use P5ych0\CardGames\Game\GameView;
use P5ych0\CardGames\Game\Score;
use P5ych0\CardGames\Game\ScoreValue;
use P5ych0\CardGames\Game\Viewer;
use P5ych0\CardGames\Games\Common\Seats;

final class PreferansView
{
    public static function render(PreferansGame $game, Viewer $viewer): GameView
    {
        $state = $game->state;
        if ($viewer->playerId !== null) {
            $game->setup->player($viewer->playerId);
        }
        $totals = PreferansScore::totals($state['ledger'], $game->setup->options['pool'], $state['leningrad']);
        $status = match ($state['phase']) {
            'finished' => GameStatus::Finished,
            'between' => GameStatus::Waiting,
            default => GameStatus::Active,
        };
        $lines = [...self::round($game), ...self::table($game), ...self::hands($game, $viewer)];

        return new GameView(
            $state['leningrad'] ? 'Preferans - Leningrad' : 'Preferans - Sochi',
            $state['phase'],
            $status,
            $lines,
            $viewer->playerId === null ? [] : PreferansActions::forPlayer($game, $viewer->playerId),
            self::scores($game, $totals),
            $status->isTerminal() ? self::result($totals) : null,
        );
    }

    private static function round(PreferansGame $game): array
    {
        $state = $game->state;
        $bids = array_map(static fn (array $bid): string => $bid['actor'] . '=' . $bid['bid'], $state['bids']);
        $preference = $state['shuffle_choices'][$state['dealer']];
        $lines = [
            'Hand: ' . $state['hand'] . '/' . $game->setup->options['hands'],
            'Dealer: ' . $state['dealer'] . '; first hand: ' . $state['first'],
            'Shuffle: ' . ($preference === '' ? 'choose before your first deal' : $game->shufflers->choices()[$preference]),
            'Cutter: ' . PreferansSeats::cutter(Seats::ids($game->setup), $state['dealer'])
                . '; cut: ' . ($state['cut'] ?: 'pending'),
            'Contract: ' . ($state['contract'] ?: 'not declared'),
            'Declarer: ' . ($state['declarer'] ?: '-'),
            'Auction: ' . (implode(', ', $bids) ?: '-'),
        ];
        if (!in_array($state['phase'], ['between', 'finished'], true)) {
            $lines[] = 'To act: ' . $state['actor']
                . ($state['phase'] === 'play' ? '; playing from ' . $state['turn'] . ' hand' : '');
        }
        if (count($game->setup->players) === 4) {
            $lines[] = $state['whists'][$state['dealer']] === 'whist'
                ? 'Dealer controls: ' . $state['dealer_hand'] : 'Sitting dealer: ' . $state['dealer'];
        }
        if ($state['votes'] !== []) {
            $lines[] = 'Early settlement votes: ' . implode(', ', $state['votes']);
        }

        return $lines;
    }

    private static function table(PreferansGame $game): array
    {
        $state = $game->state;
        $lines = [];
        $hiddenKitty = count($game->setup->players) === 2 && $state['contract'] === 'raspasy';
        if ($state['kitty'] !== [] && !$hiddenKitty) {
            $kitty = $state['contract'] === 'raspasy'
                ? array_slice($state['kitty'], 0, min(2, count($state['log']) + 1)) : $state['kitty'];
            $lines[] = 'Exposed kitty: ' . implode(', ', $kitty);
        }
        foreach ($state['trick'] as $id => $card) {
            $lines[] = 'Current trick: ' . $id . ' played ' . $game->table->code($card);
        }
        if ($state['log'] !== []) {
            $last = $state['log'][array_key_last($state['log'])];
            $lines[] = 'Last trick: ' . implode(', ', $last['cards']) . '; won by ' . $last['winner'];
        }

        return $lines;
    }

    private static function hands(PreferansGame $game, Viewer $viewer): array
    {
        $state = $game->state;
        $lines = [];
        foreach (Seats::ids($game->setup) as $id) {
            $hand = $game->table->codes(Seats::hand($id));
            $visible = $viewer->playerId === $id || ($viewer->playerId === $state['dealer'] && $state['dealer_hand'] === $id) || ($state['open'] && $id !== $state['declarer']);
            $lines[] = $id . ': ' . ($visible ? (implode(', ', $hand) ?: 'empty') : count($hand) . ' cards')
                . '; tricks ' . $state['tricks'][$id] . '; defence ' . ($state['whists'][$id] ?: '-');
        }
        if (count($game->setup->players) === 2) {
            $dummy = $game->table->codes(Seats::hand(PreferansSeats::DUMMY));
            $lines[] = 'Dummy: ' . ($state['open'] ? implode(', ', $dummy) : count($dummy) . ' cards')
                . '; tricks ' . $state['tricks'][PreferansSeats::DUMMY];
        }
        $beforeFirstCard = $state['log'] === [] && $state['trick'] === [];
        if ($viewer->playerId === $state['declarer'] && $beforeFirstCard && $game->table->ids('discard') !== []) {
            $lines[] = 'Your discard: ' . implode(', ', $game->table->codes('discard'));
        }

        return $lines;
    }

    private static function scores(PreferansGame $game, array $totals): array
    {
        $state = $game->state;
        $scores = [];
        foreach ($game->setup->players as $player) {
            $id = $player->id;
            $scores[] = new Score($id, $player->name, 'current-hand', ['tricks' => new ScoreValue($state['tricks'][$id])]);
            $components = [
                'pool' => new ScoreValue($state['ledger']['pool'][$id]),
                'mountain' => new ScoreValue($state['ledger']['mountain'][$id]),
                'settlement' => $totals[$id],
            ];
            foreach (Seats::ids($game->setup) as $other) {
                if ($other !== $id) {
                    $components['whists-against-' . $other] = new ScoreValue($state['ledger']['whists'][$id][$other]);
                }
            }
            $scores[] = new Score($id, $player->name, 'match', $components);
        }

        return $scores;
    }

    private static function result(array $totals): GameResult
    {
        $ranks = array_map(static fn (ScoreValue $score): int => $score->numerator, $totals);
        $values = array_values(array_unique($ranks));
        rsort($values);
        $ranking = array_map(static fn (int $value): array => array_keys(array_filter(
            $ranks,
            static fn (int $score): bool => $score === $value,
        )), $values);

        return new GameResult(
            'completed',
            'Exact zero-sum whist settlement, including unfinished pools.',
            $ranking[0],
            ranking: $ranking
        );
    }
}
