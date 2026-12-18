<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\Holdem;

use P5ych0\CardGames\Game\ActionDefinition;
use P5ych0\CardGames\Game\GameResult;
use P5ych0\CardGames\Game\GameStatus;
use P5ych0\CardGames\Game\GameView;
use P5ych0\CardGames\Game\Score;
use P5ych0\CardGames\Game\ScoreValue;
use P5ych0\CardGames\Game\Viewer;
use P5ych0\CardGames\Games\Common\CardGame;
use P5ych0\CardGames\Games\Common\Seats;
use P5ych0\CardGames\Input\Field;
use P5ych0\CardGames\Input\InputSchema;
use P5ych0\CardGames\Input\InputType;

final class HoldemGame extends CardGame
{
    public function view(Viewer $viewer): GameView
    {
        $s = $this->state;
        $lines = ['Hand: ' . $s['hand'] . '/' . $this->setup->options['hands'], 'Button: ' . $s['button'],
            'Street: ' . $s['street'], 'Board: ' . (implode(', ', $this->table->codes('board')) ?: '-'),
            'Pot: ' . $s['chips']['pot'], 'Current bet: ' . $s['round']['to_call']];
        $scores = $stacks = [];
        if ($s['phase'] === 'betting') {
            $lines[] = 'To act: ' . $s['actor'];
        }
        foreach ($this->setup->players as $player) {
            $id = $player->id;
            $stacks[$id] = $s['chips'][Seats::wallet($id)];
            $lines[] = $id . ': ' . $stacks[$id] . ' chips; committed ' . $s['contributions'][$id]
                . (in_array($id, $s['folded'], true) ? '; folded' : '');
            $scores[] = new Score($id, $player->name, 'match', ['chips' => new ScoreValue($stacks[$id]),
                'committed' => new ScoreValue($s['contributions'][$id])]);
        }
        if ($viewer->playerId !== null) {
            $this->setup->player($viewer->playerId);
            $lines[] = 'Your hand: ' . (implode(', ', $this->table->codes(Seats::hand($viewer->playerId))) ?: '-');
        }
        if ($s['phase'] !== 'betting') {
            $last = $s['history'][array_key_last($s['history'])];
            if (count($last['live']) > 1) {
                foreach ($last['hands'] as $id => $cards) {
                    $lines[] = $id . ' shows ' . implode(', ', $cards) . ': ' . PokerHand::label(PokerHand::best([...$last['board'], ...$cards]));
                }
            }
            foreach ($last['pots'] as $index => $pot) {
                $lines[] = ($pot['refund'] ? 'Uncalled return ' : 'Pot ') . ($index + 1) . ': ' . $pot['amount'] . ' to ' . implode(', ', $pot['winners']);
            }
        }
        $terminal = $s['phase'] === 'finished';
        $ranking = [];
        $amounts = array_unique(array_values($stacks));
        rsort($amounts);
        foreach ($amounts as $amount) {
            $ranking[] = array_keys(array_filter($stacks, static fn (int $n): bool => $n === $amount));
        }

        return new GameView('No-Limit Texas Holdem', $s['phase'], $terminal ? GameStatus::Finished
            : ($s['phase'] === 'between' ? GameStatus::Waiting : GameStatus::Active), $lines,
            $viewer->playerId === null ? [] : $this->actions($viewer->playerId), $scores,
            $terminal ? new GameResult('completed', 'Final chip standings.', $ranking[0], ranking: $ranking) : null);
    }

    private function actions(string $actor): array
    {
        $s = $this->state;
        if ($s['phase'] === 'between') {
            return [new ActionDefinition('next', 'Deal next hand')];
        }
        if ($s['phase'] !== 'betting' || $s['actor'] !== $actor) {
            return [];
        }
        $round = $s['round'];
        $stack = $s['chips'][Seats::wallet($actor)];
        $call = max(0, $round['to_call'] - $round['street'][$actor]);
        $actions = [new ActionDefinition('fold', 'Fold'), new ActionDefinition($call === 0 ? 'check' : 'call',
            $call === 0 ? 'Check' : 'Call ' . min($call, $stack))];
        $others = array_filter(HoldemPlay::live($this), static fn (string $id): bool => $id !== $actor && $s['chips'][Seats::wallet($id)] > 0);
        $maximum = $round['street'][$actor] + $stack;
        $raise = Betting::canRaise($round, $actor) && $others !== [] && $maximum > $round['to_call'];
        if ($raise && $maximum >= Betting::minimum($round)) {
            $actions[] = new ActionDefinition('raise', 'Bet / raise to a street total', new InputSchema(
                new Field('total', 'Total chips on this street', InputType::Integer, minimum: Betting::minimum($round), maximum: $maximum),
            ));
        }
        if ($raise || $stack <= $call) {
            $actions[] = new ActionDefinition('all-in', 'All-in: commit remaining ' . $stack);
        }

        return $actions;
    }

    protected function apply(string $actor, string $action, array $arguments): void
    {
        if ($action === 'next') {
            HoldemPlay::deal($this, true);
        } else {
            HoldemPlay::action($this, $actor, $action, $arguments);
        }
    }
}
