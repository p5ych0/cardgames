<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\TwentyOne;

use P5ych0\CardGames\Game\GameResult;
use P5ych0\CardGames\Game\GameStatus;
use P5ych0\CardGames\Game\GameView;
use P5ych0\CardGames\Game\Score;
use P5ych0\CardGames\Game\ScoreValue;
use P5ych0\CardGames\Game\Viewer;
use P5ych0\CardGames\Games\Common\Seats;

final class BankingView
{
    public static function render(TwentyOneGame $game, Viewer $viewer): GameView
    {
        $state = $game->state;
        $boundary = in_array($state['phase'], ['between', 'finished'], true);
        $lines = self::summary($game, $viewer, $boundary);
        [$scores, $profits] = self::players($game, $viewer, $boundary, $lines);
        array_push($lines, ...self::payouts($game));
        if ($viewer->playerId !== null) {
            $game->setup->player($viewer->playerId);
        }
        $terminal = $state['phase'] === 'finished';

        return new GameView(
            $state['blackjack'] ? 'Blackjack' : 'Ochko (21)',
            $state['phase'],
            $terminal ? GameStatus::Finished
            : ($boundary ? GameStatus::Waiting : GameStatus::Active),
            $lines,
            $viewer->playerId === null ? [] : BankingActions::forPlayer($game, $viewer->playerId),
            $scores,
            $terminal ? new GameResult(
                'completed',
                'Settled virtual-chip profit against the bank.',
                array_keys(array_filter($profits, static fn (int $n): bool => $n > 0)),
                array_keys(array_filter($profits, static fn (int $n): bool => $n < 0))
            ) : null
        );
    }

    private static function summary(TwentyOneGame $game, Viewer $viewer, bool $boundary): array
    {
        $state = $game->state;
        $lines = ['Round: ' . $state['hand'] . '/' . $game->setup->options['hands'], 'Bank: ' . ($state['banker'] ?: 'automatic house'),
            'Stakes use whole chips; payouts may include half chips.', 'Bank free chips: ' . self::chips($state['chips'][(new BankingMoney($game))->bank()])];
        if (!$boundary) {
            $lines[] = 'To act: ' . $state['actor'] . ($state['phase'] === 'player' ? '; hand ' . ($state['hand_index'] + 1) : '');
        }
        $dealer = $game->table->codes('dealer');
        if ($dealer !== []) {
            $visible = $boundary || (!$state['blackjack'] && $viewer->playerId === $state['banker']);
            $lines[] = $visible ? 'Bank hand: ' . implode(', ', $dealer)
                : ($state['blackjack'] ? 'Bank shows: ' . $dealer[0] . '; hole card hidden' : 'Bank hand: ' . count($dealer) . ' cards');
        }

        return $lines;
    }

    private static function players(TwentyOneGame $game, Viewer $viewer, bool $boundary, array &$lines): array
    {
        $state = $game->state;
        $scores = $profits = [];
        foreach ($game->setup->players as $player) {
            $id = $player->id;
            $wallet = Seats::wallet($id);
            $bankroll = ($boundary ? $state['chips'] : $state['before'])[$wallet];
            $profits[$id] = $bankroll - 2 * $game->setup->options['stack'];
            $lines[] = $id . ': ' . self::chips($state['chips'][$wallet]) . ' free chips';
            $scores[] = new Score($id, $player->name, 'match', ['bankroll' => new ScoreValue($bankroll, 2),
                'settled-profit' => new ScoreValue($profits[$id], 2)]);
            array_push($lines, ...self::hands($game, $viewer, $id, $boundary));
        }

        return [$scores, $profits];
    }

    private static function hands(TwentyOneGame $game, Viewer $viewer, string $id, bool $boundary): array
    {
        $state = $game->state;
        $lines = [];
        foreach ($state['hands'][$id] as $index => $hand) {
            $cards = $game->table->codes($hand['zone']);
            $value = HandValue::of($cards, $state['blackjack'], $game->setup->options, $hand['split']);
            $announced = !$state['blackjack'] && ($value['bust'] || $value['golden'] || ($game->setup->options['instant-21'] && $value['total'] === 21));
            $visible = $state['blackjack'] || $viewer->playerId === $id || $boundary || $announced;
            $description = $visible ? (implode(', ', $cards) ?: 'awaiting deal') : count($cards) . ' cards';
            if ($visible && $cards !== []) {
                $description .= '; ' . ($value['golden'] ? 'golden aces' : ($value['natural'] ? 'blackjack' : (string) $value['total']));
            }
            $lines[] = $id . ' hand ' . ($index + 1) . ': ' . $description . '; stake ' . self::chips($hand['bet']) . '; ' . $hand['status'];
        }

        return $lines;
    }

    private static function payouts(TwentyOneGame $game): array
    {
        $state = $game->state;
        $lines = [];
        if ($state['history'] !== []) {
            $last = $state['history'][array_key_last($state['history'])];
            foreach ($last['payouts'] as $id => $paid) {
                $lines[] = 'Last round returned to ' . $id . ': ' . self::chips(array_sum($paid)) . ' (including returned stakes; insurance separate)';
            }
        }

        return $lines;
    }

    public static function chips(int $units): string
    {
        return ($units < 0 ? '-' : '') . intdiv(abs($units), 2) . (abs($units) % 2 === 0 ? '' : '.5');
    }
}
