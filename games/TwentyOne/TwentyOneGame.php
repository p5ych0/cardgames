<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\TwentyOne;

use P5ych0\CardGames\Game\ActionDefinition;
use P5ych0\CardGames\Game\GameResult;
use P5ych0\CardGames\Game\GameStatus;
use P5ych0\CardGames\Game\GameView;
use P5ych0\CardGames\Game\Score;
use P5ych0\CardGames\Game\ScoreValue;
use P5ych0\CardGames\Game\Viewer;
use P5ych0\CardGames\Games\Common\CardGame;
use P5ych0\CardGames\Games\Common\Cards;
use P5ych0\CardGames\Games\Common\Seats;
use P5ych0\CardGames\Input\Field;
use P5ych0\CardGames\Input\InputSchema;
use P5ych0\CardGames\Input\InputType;

final class TwentyOneGame extends CardGame
{
    public function view(Viewer $viewer): GameView
    {
        $s = $this->state;
        $boundary = in_array($s['phase'], ['between', 'finished'], true);
        $lines = ['Round: ' . $s['hand'] . '/' . $this->setup->options['hands'], 'Bank: ' . ($s['banker'] ?: 'automatic house'),
            'Stakes use whole chips; payouts may include half chips.', 'Bank free chips: ' . self::chips($s['chips'][BankingMoney::bank($this)])];
        if (!$boundary) {
            $lines[] = 'To act: ' . $s['actor'] . ($s['phase'] === 'player' ? '; hand ' . ($s['hand_index'] + 1) : '');
        }
        $dealer = $this->table->codes('dealer');
        if ($dealer !== []) {
            $visible = $boundary || (!$s['blackjack'] && $viewer->playerId === $s['banker']);
            $lines[] = $visible ? 'Bank hand: ' . implode(', ', $dealer)
                : ($s['blackjack'] ? 'Bank shows: ' . $dealer[0] . '; hole card hidden' : 'Bank hand: ' . count($dealer) . ' cards');
        }
        $scores = $profits = [];
        foreach ($this->setup->players as $player) {
            $id = $player->id;
            $wallet = Seats::wallet($id);
            $bankroll = ($boundary ? $s['chips'] : $s['before'])[$wallet];
            $profits[$id] = $bankroll - 2 * $this->setup->options['stack'];
            $lines[] = $id . ': ' . self::chips($s['chips'][$wallet]) . ' free chips';
            $scores[] = new Score($id, $player->name, 'match', ['bankroll' => new ScoreValue($bankroll, 2),
                'settled-profit' => new ScoreValue($profits[$id], 2)]);
            foreach ($s['hands'][$id] as $index => $hand) {
                $cards = $this->table->codes($hand['zone']);
                $value = HandValue::of($cards, $s['blackjack'], $this->setup->options, $hand['split']);
                $announced = !$s['blackjack'] && ($value['bust'] || $value['golden'] || ($this->setup->options['instant-21'] && $value['total'] === 21));
                $visible = $s['blackjack'] || $viewer->playerId === $id || $boundary || $announced;
                $description = $visible ? (implode(', ', $cards) ?: 'awaiting deal') : count($cards) . ' cards';
                if ($visible && $cards !== []) {
                    $description .= '; ' . ($value['golden'] ? 'golden aces' : ($value['natural'] ? 'blackjack' : (string) $value['total']));
                }
                $lines[] = $id . ' hand ' . ($index + 1) . ': ' . $description . '; stake ' . self::chips($hand['bet']) . '; ' . $hand['status'];
            }
        }
        if ($s['history'] !== []) {
            $last = $s['history'][array_key_last($s['history'])];
            foreach ($last['payouts'] as $id => $paid) {
                $lines[] = 'Last round returned to ' . $id . ': ' . self::chips(array_sum($paid)) . ' (including returned stakes; insurance separate)';
            }
        }
        if ($viewer->playerId !== null) {
            $this->setup->player($viewer->playerId);
        }
        $terminal = $s['phase'] === 'finished';

        return new GameView($s['blackjack'] ? 'Blackjack' : 'Ochko (21)', $s['phase'], $terminal ? GameStatus::Finished
            : ($boundary ? GameStatus::Waiting : GameStatus::Active), $lines,
            $viewer->playerId === null ? [] : $this->actions($viewer->playerId), $scores,
            $terminal ? new GameResult('completed', 'Settled virtual-chip profit against the bank.',
                array_keys(array_filter($profits, static fn (int $n): bool => $n > 0)),
                array_keys(array_filter($profits, static fn (int $n): bool => $n < 0))) : null);
    }

    private function actions(string $actor): array
    {
        $s = $this->state;
        if ($s['phase'] === 'between') {
            return [new ActionDefinition('next', 'Start the next round')];
        }
        if ($s['phase'] === 'finished' || $actor !== $s['actor']) {
            return [];
        }
        if ($s['phase'] === 'betting') {
            return [new ActionDefinition('bet', 'Place a whole-chip stake', new InputSchema(new Field('amount', 'Stake in chips', InputType::Integer,
                minimum: $this->setup->options['min-bet'], maximum: BankingMoney::maximum($this, $actor)))),
                new ActionDefinition('sit-out', 'Sit out this round')];
        }
        if ($s['phase'] === 'insurance') {
            $bet = intdiv($s['hands'][$actor][0]['bet'], 2);
            $actions = [new ActionDefinition('decline', 'Decline insurance')];
            if (BankingMoney::affordable($this, $actor, $bet, 2 * $bet)) {
                $actions[] = new ActionDefinition('insure', 'Insure for ' . self::chips($bet));
            }

            return $actions;
        }
        $actions = [new ActionDefinition('hit', 'Draw one card'), new ActionDefinition('stand', 'Stand')];
        if ($s['phase'] === 'bank' || !$s['blackjack']) {
            return $actions;
        }
        $hand = $s['hands'][$actor][$s['hand_index']];
        $cards = $this->table->codes($hand['zone']);
        if (count($cards) !== 2) {
            return $actions;
        }
        $funded = BankingMoney::affordable($this, $actor, $hand['bet'], $hand['bet']);
        if ($funded && (!$hand['split'] || $this->setup->options['double-after-split'])) {
            $actions[] = new ActionDefinition('double', 'Double the stake; receive exactly one card');
        }
        $ranks = array_map(Cards::rank(...), $cards);
        $pair = $ranks[0] === $ranks[1] || ($this->setup->options['split-tens'] && min($ranks) >= 10 && max($ranks) <= 13);
        if ($funded && $pair && !$hand['aces'] && count($s['hands'][$actor]) < $this->setup->options['max-split-hands']) {
            $actions[] = new ActionDefinition('split', 'Split into separately staked hands');
        }
        if (!$hand['split'] && $this->setup->options['surrender']) {
            $actions[] = new ActionDefinition('surrender', 'Late surrender; lose half the stake');
        }

        return $actions;
    }

    protected function apply(string $actor, string $action, array $arguments): void
    {
        match ($action) {
            'next' => BankingPlay::round($this, true),
            'bet', 'sit-out' => BankingPlay::bet($this, $actor, $arguments['amount'] ?? null),
            'insure', 'decline' => BankingPlay::insure($this, $actor, $action === 'insure'),
            default => BankingPlay::play($this, $actor, $action),
        };
    }

    private static function chips(int $units): string
    {
        return ($units < 0 ? '-' : '') . intdiv(abs($units), 2) . (abs($units) % 2 === 0 ? '' : '.5');
    }
}
