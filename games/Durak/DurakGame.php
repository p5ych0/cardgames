<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\Durak;

use P5ych0\CardGames\Game\ActionDefinition;
use P5ych0\CardGames\Game\GameResult;
use P5ych0\CardGames\Game\GameStatus;
use P5ych0\CardGames\Game\GameView;
use P5ych0\CardGames\Game\RefundableBeforePlay;
use P5ych0\CardGames\Game\Score;
use P5ych0\CardGames\Game\ScoreValue;
use P5ych0\CardGames\Game\Viewer;
use P5ych0\CardGames\Games\Common\CardGame;
use P5ych0\CardGames\Games\Common\DealFlow;
use P5ych0\CardGames\Games\Common\Seats;
use P5ych0\CardGames\Input\Field;
use P5ych0\CardGames\Input\InputSchema;
use P5ych0\CardGames\Input\InputType;

final class DurakGame extends CardGame implements RefundableBeforePlay
{
    public function canRefundOriginalContributions(): bool
    {
        return $this->state['hand'] === 1 && $this->state['bout'] === 1 && $this->table->ids('attack') === [];
    }

    public function view(Viewer $viewer): GameView
    {
        if ((new DealFlow($this))->pending()) {
            return (new DealFlow($this))->view($viewer, $this->state['transfer'] ? 'Transfer Durak' : 'Throw-in Durak');
        }
        $state = $this->state;
        $lines = ['Hand: ' . $state['hand'] . '/' . $this->setup->options['hands'], 'Exposed trump: ' . $state['trump_card'],
            'Stock: ' . $this->table->remaining(), 'Attacker: ' . $state['attacker'] . '; defender: ' . $state['defender'],
            'Attacks: ' . (implode(', ', $this->table->codes('attack')) ?: '-'),
            'Covers: ' . (implode(', ', $this->table->codes('cover')) ?: '-')];
        $scores = [];
        if (!in_array($state['phase'], ['between', 'finished'], true)) {
            $lines[] = 'To act: ' . $state['actor'];
        }
        $losses = $this->losses();
        foreach ($this->setup->players as $player) {
            $hand = Seats::hand($player->id);
            $lines[] = $player->id . ': ' . count($this->table->ids($hand)) . ' cards';
            $scores[] = new Score($player->id, $player->name, 'match', ['losses' => new ScoreValue($losses[$player->id])]);
        }
        if ($viewer->playerId !== null) {
            $this->setup->player($viewer->playerId);
            $lines[] = 'Your hand: ' . (implode(', ', $this->table->codes(Seats::hand($viewer->playerId))) ?: '-');
        }
        $terminal = $state['phase'] === 'finished';
        $result = $terminal ? self::result($losses) : null;

        return new GameView(
            $state['transfer'] ? 'Transfer Durak' : 'Throw-in Durak',
            $state['phase'],
            $terminal ? GameStatus::Finished : ($state['phase'] === 'between' ? GameStatus::Waiting : GameStatus::Active),
            $lines,
            $viewer->playerId === null ? [] : $this->actions($viewer->playerId),
            $scores,
            $result
        );
    }

    private function losses(): array
    {
        $losses = array_fill_keys(Seats::ids($this->setup), 0);
        foreach ($this->state['history'] as $loser) {
            if ($loser !== '') {
                ++$losses[$loser];
            }
        }

        return $losses;
    }

    private static function result(array $losses): GameResult
    {
        $losers = array_keys(array_filter($losses, static fn (int $count): bool => $count === max($losses)));
        $winners = array_keys(array_filter($losses, static fn (int $count): bool => $count === min($losses)));
        $tie = min($losses) === max($losses);

        return new GameResult($tie ? 'draw' : 'completed', 'Match scored by fewest losses.', $tie ? [] : $winners, $tie ? [] : $losers);
    }

    private function actions(string $actor): array
    {
        $state = $this->state;
        if ($state['phase'] === 'between') {
            return [new ActionDefinition('next', 'Deal the next hand')];
        }
        if ($state['phase'] === 'finished' || $state['actor'] !== $actor) {
            return [];
        }
        return in_array($state['phase'], ['attack', 'throw'], true) ? $this->attackActions($actor) : $this->defenceActions($actor);
    }

    private function attackActions(string $actor): array
    {
        $state = $this->state;
        $actions = [];
        $choices = $this->table->choices(Seats::hand($actor), DurakRules::attackCards($this, $actor));
        if ($choices !== []) {
            $actions[] = new ActionDefinition('attack', 'Attack / throw in', new InputSchema(new Field(
                'cards',
                'Cards',
                InputType::Choices,
                minimum: 1,
                maximum: $state['limit'] - count($this->table->ids('attack')),
                choices: $choices
            )));
        }
        if ($state['phase'] === 'throw') {
            $actions[] = new ActionDefinition('pass', 'Pass this throw-in opportunity');
        }

        return $actions;
    }

    private function defenceActions(string $actor): array
    {
        $actions = [];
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

        return $actions;
    }

    protected function apply(string $actor, string $action, array $arguments): void
    {
        if ((new DealFlow($this))->pending()) {
            if ((new DealFlow($this))->act($actor, $action, $arguments)) {
                (new DurakPlay($this))->deal();
            }

            return;
        }
        switch ($action) {
            case 'attack':
            case 'transfer':
                (new DurakPlay($this))->attack($actor, $arguments['cards'], $action === 'transfer');
                break;
            case 'defend':
                (new DurakPlay($this))->defend($arguments['attack'], $arguments['card']);
                break;
            case 'take':
                $this->state['taking'] = true;
                $this->state['passed'] = [];
                (new DurakPlay($this))->offer();
                break;
            case 'pass':
                $this->state['passed'][] = $actor;
                (new DurakPlay($this))->offer();
                break;
            case 'next':
                (new DurakDeal($this))->prepare(true);
                break;
        }
    }
}
