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
use P5ych0\CardGames\Games\Common\DealFlow;
use P5ych0\CardGames\Games\Common\Seats;
use P5ych0\CardGames\Input\Field;
use P5ych0\CardGames\Input\InputSchema;
use P5ych0\CardGames\Input\InputType;

final class HoldemGame extends CardGame
{
    public function view(Viewer $viewer): GameView
    {
        if ((new DealFlow($this))->pending()) {
            return (new DealFlow($this))->view($viewer, 'No-Limit Texas Holdem');
        }
        $state = $this->state;
        $lines = ['Hand: ' . $state['hand'] . '/' . $this->setup->options['hands'], 'Button: ' . $state['button'],
            'Street: ' . $state['street'], 'Board: ' . (implode(', ', $this->table->codes('board')) ?: '-'),
            'Pot: ' . $state['chips']['pot'], 'Current bet: ' . $state['round']['to_call']];
        if ($state['phase'] === 'betting') {
            $lines[] = 'To act: ' . $state['actor'];
        }
        [$scores, $stacks] = $this->players($lines);
        if ($viewer->playerId !== null) {
            $this->setup->player($viewer->playerId);
            $lines[] = 'Your hand: ' . (implode(', ', $this->table->codes(Seats::hand($viewer->playerId))) ?: '-');
        }
        array_push($lines, ...$this->showdown());
        $terminal = $state['phase'] === 'finished';
        $ranking = self::ranking($stacks);

        return new GameView(
            'No-Limit Texas Holdem',
            $state['phase'],
            $terminal ? GameStatus::Finished
            : ($state['phase'] === 'between' ? GameStatus::Waiting : GameStatus::Active),
            $lines,
            $viewer->playerId === null ? [] : $this->actions($viewer->playerId),
            $scores,
            $terminal ? new GameResult('completed', 'Final chip standings.', $ranking[0], ranking: $ranking) : null
        );
    }

    private function players(array &$lines): array
    {
        $state = $this->state;
        $scores = $stacks = [];
        foreach ($this->setup->players as $player) {
            $id = $player->id;
            $stacks[$id] = $state['chips'][Seats::wallet($id)];
            $lines[] = $id . ': ' . $stacks[$id] . ' chips; committed ' . $state['contributions'][$id]
                . (in_array($id, $state['folded'], true) ? '; folded' : '');
            $scores[] = new Score($id, $player->name, 'match', ['chips' => new ScoreValue($stacks[$id]),
                'committed' => new ScoreValue($state['contributions'][$id])]);
        }

        return [$scores, $stacks];
    }

    private static function ranking(array $stacks): array
    {
        $ranking = [];
        $amounts = array_unique(array_values($stacks));
        rsort($amounts);
        foreach ($amounts as $amount) {
            $ranking[] = array_keys(array_filter($stacks, static fn (int $n): bool => $n === $amount));
        }

        return $ranking;
    }

    private function showdown(): array
    {
        $state = $this->state;
        $lines = [];
        if ($state['phase'] !== 'betting') {
            $last = $state['history'][array_key_last($state['history'])];
            if (count($last['live']) > 1) {
                foreach ($last['hands'] as $id => $cards) {
                    $lines[] = $id . ' shows ' . implode(', ', $cards) . ': ' . PokerHand::label(PokerHand::best([...$last['board'], ...$cards]));
                }
            }
            foreach ($last['pots'] as $index => $pot) {
                $lines[] = ($pot['refund'] ? 'Uncalled return ' : 'Pot ') . ($index + 1) . ': ' . $pot['amount'] . ' to ' . implode(', ', $pot['winners']);
            }
        }

        return $lines;
    }

    private function actions(string $actor): array
    {
        $state = $this->state;
        if ($state['phase'] === 'between') {
            return [new ActionDefinition('next', 'Deal next hand')];
        }
        if ($state['phase'] !== 'betting' || $state['actor'] !== $actor) {
            return [];
        }
        $round = $state['round'];
        $stack = $state['chips'][Seats::wallet($actor)];
        $call = max(0, $round['to_call'] - $round['street'][$actor]);
        $actions = [new ActionDefinition('fold', 'Fold'), new ActionDefinition(
            $call === 0 ? 'check' : 'call',
            $call === 0 ? 'Check' : 'Call ' . min($call, $stack)
        )];
        $others = array_filter((new HoldemPlay($this))->live(), static fn (string $id): bool => $id !== $actor && $state['chips'][Seats::wallet($id)] > 0);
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
        if ((new DealFlow($this))->pending()) {
            if ((new DealFlow($this))->act($actor, $action, $arguments)) {
                (new HoldemPlay($this))->deal();
            }

            return;
        }
        if ($action === 'next') {
            (new HoldemDeal($this))->prepare(true);
        } else {
            (new HoldemPlay($this))->action($actor, $action, $arguments);
        }
    }
}
