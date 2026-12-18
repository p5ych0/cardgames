<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\Durak;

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

final class DurakGame extends CardGame
{
    public function view(Viewer $viewer): GameView
    {
        $s = $this->state;
        $lines = ['Hand: ' . $s['hand'] . '/' . $this->setup->options['hands'], 'Exposed trump: ' . $s['trump_card'],
            'Stock: ' . $this->table->deck->count(), 'Attacker: ' . $s['attacker'] . '; defender: ' . $s['defender'],
            'Attacks: ' . (implode(', ', $this->table->codes('attack')) ?: '-'),
            'Covers: ' . (implode(', ', $this->table->codes('cover')) ?: '-')];
        $scores = [];
        if (!in_array($s['phase'], ['between', 'finished'], true)) {
            $lines[] = 'To act: ' . $s['actor'];
        }
        $losses = array_fill_keys(Seats::ids($this->setup), 0);
        foreach ($s['history'] as $loser) {
            if ($loser !== '') {
                ++$losses[$loser];
            }
        }
        foreach ($this->setup->players as $player) {
            $hand = Seats::hand($player->id);
            $lines[] = $player->id . ': ' . count($this->table->ids($hand)) . ' cards';
            $scores[] = new Score($player->id, $player->name, 'match', ['losses' => new ScoreValue($losses[$player->id])]);
        }
        if ($viewer->playerId !== null) {
            $this->setup->player($viewer->playerId);
            $lines[] = 'Your hand: ' . (implode(', ', $this->table->codes(Seats::hand($viewer->playerId))) ?: '-');
        }
        $terminal = $s['phase'] === 'finished';
        $result = null;
        if ($terminal) {
            $losers = array_keys(array_filter($losses, static fn (int $n): bool => $n === max($losses)));
            $winners = array_keys(array_filter($losses, static fn (int $n): bool => $n === min($losses)));
            $tie = min($losses) === max($losses);
            $result = new GameResult($tie ? 'draw' : 'completed', 'Match scored by fewest losses.', $tie ? [] : $winners, $tie ? [] : $losers);
        }

        return new GameView($s['transfer'] ? 'Transfer Durak' : 'Throw-in Durak', $s['phase'],
            $terminal ? GameStatus::Finished : ($s['phase'] === 'between' ? GameStatus::Waiting : GameStatus::Active),
            $lines, $viewer->playerId === null ? [] : $this->actions($viewer->playerId), $scores, $result);
    }

    private function actions(string $actor): array
    {
        $s = $this->state;
        if ($s['phase'] === 'between') {
            return [new ActionDefinition('next', 'Deal the next hand')];
        }
        if ($s['phase'] === 'finished' || $s['actor'] !== $actor) {
            return [];
        }
        $actions = [];
        if (in_array($s['phase'], ['attack', 'throw'], true)) {
            $choices = $this->table->choices(Seats::hand($actor), DurakRules::attackCards($this, $actor));
            if ($choices !== []) {
                $actions[] = new ActionDefinition('attack', 'Attack / throw in', new InputSchema(new Field('cards', 'Cards', InputType::Choices,
                    minimum: 1, maximum: $s['limit'] - count($this->table->ids('attack')), choices: $choices)));
            }
            if ($s['phase'] === 'throw') {
                $actions[] = new ActionDefinition('pass', 'Pass this throw-in opportunity');
            }
        } else {
            $hand = $this->table->choices(Seats::hand($actor));
            if ($hand !== []) {
                $actions[] = new ActionDefinition('defend', 'Cover an attack', new InputSchema(
                    new Field('attack', 'Uncovered attack', InputType::Choice, choices: $this->table->choices('attack', DurakRules::uncovered($this))),
                    new Field('card', 'Cover card', InputType::Choice, choices: $hand),
                ));
            }
            $actions[] = new ActionDefinition('take', 'Take after opponents finish throwing in');
            $transfer = $this->table->choices(Seats::hand($actor), DurakRules::transferCards($this));
            if ($transfer !== []) {
                $actions[] = new ActionDefinition('transfer', 'Transfer the attack clockwise', new InputSchema(
                    new Field('cards', 'Matching cards', InputType::Choices, minimum: 1, maximum: count($transfer), choices: $transfer),
                ));
            }
        }

        return $actions;
    }

    protected function apply(string $actor, string $action, array $arguments): void
    {
        switch ($action) {
            case 'attack':
            case 'transfer':
                DurakPlay::attack($this, $actor, $arguments['cards'], $action === 'transfer');
                break;
            case 'defend':
                DurakPlay::defend($this, $arguments['attack'], $arguments['card']);
                break;
            case 'take':
                $this->state['taking'] = true;
                $this->state['passed'] = [];
                DurakPlay::offer($this);
                break;
            case 'pass':
                $this->state['passed'][] = $actor;
                DurakPlay::offer($this);
                break;
            case 'next':
                ++$this->state['hand'];
                DurakPlay::deal($this, true);
                break;
        }
    }
}
