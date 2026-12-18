<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\Preferans;

use Closure;
use P5ych0\CardGames\Game\ActionDefinition;
use P5ych0\CardGames\Game\GameResult;
use P5ych0\CardGames\Game\GameStatus;
use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Game\GameView;
use P5ych0\CardGames\Game\Score;
use P5ych0\CardGames\Game\ScoreValue;
use P5ych0\CardGames\Game\Viewer;
use P5ych0\CardGames\Games\Common\CardGame;
use P5ych0\CardGames\Games\Common\CardTable;
use P5ych0\CardGames\Games\Common\Seats;
use P5ych0\CardGames\Input\Field;
use P5ych0\CardGames\Input\InputSchema;
use P5ych0\CardGames\Input\InputType;
use P5ych0\CardGames\Runtime\GameServices;

final class PreferansGame extends CardGame
{
    public function __construct(GameSetup $setup, GameServices $services, CardTable $table, array $state, public readonly ?Closure $shuffleFactory = null)
    {
        parent::__construct($setup, $services, $table, $state);
    }

    public function view(Viewer $viewer): GameView
    {
        $s = $this->state;
        $ids = Seats::ids($this->setup);
        $lines = ['Hand: ' . $s['hand'] . '/' . $this->setup->options['hands'], 'Dealer: ' . $s['dealer'] . '; first hand: ' . $s['first'],
            'Contract: ' . ($s['contract'] ?: 'not declared'), 'Declarer: ' . ($s['declarer'] ?: '-'),
            'Auction: ' . (implode(', ', array_map(static fn (array $bid): string => $bid['actor'] . '=' . $bid['bid'], $s['bids'])) ?: '-')];
        if ($s['kitty'] !== [] && !(count($ids) === 2 && $s['contract'] === 'raspasy')) {
            $kitty = $s['contract'] === 'raspasy' ? array_slice($s['kitty'], 0, min(2, count($s['log']) + 1)) : $s['kitty'];
            $lines[] = 'Exposed kitty: ' . implode(', ', $kitty);
        }
        $lines[] = 'Cutter: ' . PreferansSeats::cutter($ids, $s['dealer']) . '; cut: ' . ($s['cut'] ?: 'pending');
        if (count($ids) === 2) {
            $dummy = $this->table->codes(Seats::hand(PreferansSeats::DUMMY));
            $lines[] = 'Dummy: ' . ($s['open'] ? implode(', ', $dummy) : count($dummy) . ' cards')
                . '; tricks ' . $s['tricks'][PreferansSeats::DUMMY];
        } elseif (count($ids) === 4) {
            $lines[] = 'Sitting out: ' . $s['dealer'];
        }
        if (!in_array($s['phase'], ['between', 'finished'], true)) {
            $lines[] = 'To act: ' . $s['actor'] . ($s['phase'] === 'play' ? '; playing from ' . $s['turn'] . ' hand' : '');
        }
        foreach ($s['trick'] as $id => $card) {
            $lines[] = 'Current trick: ' . $id . ' played ' . $this->table->code($card);
        }
        if ($s['log'] !== []) {
            $last = $s['log'][array_key_last($s['log'])];
            $lines[] = 'Last trick: ' . implode(', ', $last['cards']) . '; won by ' . $last['winner'];
        }
        $scores = [];
        $totals = PreferansScore::totals($s['ledger'], $this->setup->options['pool'], $s['leningrad']);
        foreach ($this->setup->players as $player) {
            $id = $player->id;
            $hand = $this->table->codes(Seats::hand($id));
            $visible = $viewer->playerId === $id || ($s['open'] && $id !== $s['declarer']);
            $lines[] = $id . ': ' . ($visible ? (implode(', ', $hand) ?: 'empty') : count($hand) . ' cards')
                . '; tricks ' . $s['tricks'][$id] . '; defence ' . ($s['whists'][$id] ?: '-');
            $scores[] = new Score($id, $player->name, 'current-hand', ['tricks' => new ScoreValue($s['tricks'][$id])]);
            $components = ['pool' => new ScoreValue($s['ledger']['pool'][$id]), 'mountain' => new ScoreValue($s['ledger']['mountain'][$id]),
                'settlement' => $totals[$id]];
            foreach ($ids as $other) {
                if ($other !== $id) {
                    $components['whists-against-' . $other] = new ScoreValue($s['ledger']['whists'][$id][$other]);
                }
            }
            $scores[] = new Score($id, $player->name, 'match', $components);
        }
        if ($viewer->playerId !== null) {
            $this->setup->player($viewer->playerId);
            if ($viewer->playerId === $s['declarer'] && $s['log'] === [] && $s['trick'] === [] && $this->table->ids('discard') !== []) {
                $lines[] = 'Your discard: ' . implode(', ', $this->table->codes('discard'));
            }
        }
        if ($s['votes'] !== []) {
            $lines[] = 'Early settlement votes: ' . implode(', ', $s['votes']);
        }
        $terminal = $s['phase'] === 'finished';
        $ranks = array_map(static fn (ScoreValue $score): int => $score->numerator, $totals);
        $values = array_values(array_unique($ranks));
        rsort($values);
        $ranking = array_map(static fn (int $n): array => array_keys(array_filter($ranks, static fn (int $score): bool => $score === $n)), $values);

        return new GameView($s['leningrad'] ? 'Preferans - Leningrad' : 'Preferans - Sochi', $s['phase'], $terminal ? GameStatus::Finished
            : ($s['phase'] === 'between' ? GameStatus::Waiting : GameStatus::Active), $lines,
            $viewer->playerId === null ? [] : $this->actions($viewer->playerId), $scores,
            $terminal ? new GameResult('completed', 'Exact zero-sum whist settlement, including unfinished pools.', $ranking[0], ranking: $ranking) : null);
    }

    private function actions(string $actor): array
    {
        $s = $this->state;
        if ($s['phase'] === 'between') {
            $actions = [$s['votes'] === [] ? new ActionDefinition('next', 'Deal the next hand') : new ActionDefinition('continue', 'Decline early settlement and continue')];
            if (!in_array($actor, $s['votes'], true)) {
                $actions[] = new ActionDefinition('end', 'Agree to settle now (requires every participant)');
            }

            return $actions;
        }
        if ($s['phase'] === 'finished' || $s['actor'] !== $actor) {
            return [];
        }
        if ($s['phase'] === 'cut') {
            return [new ActionDefinition('cut', 'Move a top packet to the bottom', new InputSchema(
                new Field('count', 'Number of cards to cut', InputType::Integer, minimum: 4, maximum: 28),
            ))];
        }
        if ($s['phase'] === 'deal') {
            return [new ActionDefinition('deal', 'Deal five circuits of pairs and a two-card kitty')];
        }
        if ($s['phase'] === 'auction') {
            $bidders = PreferansSeats::bidders(Seats::ids($this->setup), $s['dealer']);
            $choices = Auction::choices(PreferansPlay::auction($this), $bidders, $bidders[0], PreferansPlay::minimum($this));
            $actions = [new ActionDefinition('pass', 'Pass for the rest of this auction')];
            if ($choices !== []) {
                $actions[] = new ActionDefinition('bid', 'Bid a contract', new InputSchema(new Field('contract', 'Bid', InputType::Choice, choices: $choices)));
            }

            return $actions;
        }
        if ($s['phase'] === 'declare') {
            $auction = PreferansPlay::auction($this);
            $bid = array_keys(Contracts::all())[$auction['high']];
            $choices = array_filter(Contracts::all(), static fn (string $contract): bool => $bid === 'misere'
                ? $contract === 'misere' : $contract !== 'misere' && Contracts::index($contract) >= $auction['high'], ARRAY_FILTER_USE_KEY);

            return [new ActionDefinition('declare', 'Discard two cards and declare the contract', new InputSchema(
                new Field('discard', 'Private discard', InputType::Choices, minimum: 2, maximum: 2, choices: $this->table->choices(Seats::hand($actor))),
                new Field('contract', 'Final contract', InputType::Choice, choices: $choices),
            ))];
        }
        if ($s['phase'] === 'play') {
            $zone = Seats::hand($s['turn']);
            $hand = array_combine($this->table->ids($zone), $this->table->codes($zone));
            $legal = Tricks::legal($hand, array_map($this->table->code(...), $s['trick']), PreferansPlay::forced($this), Contracts::trump($s['contract']));

            return [new ActionDefinition('play', 'Play from ' . $s['turn'] . ' hand', new InputSchema(
                new Field('card', 'Legal card', InputType::Choice, choices: $this->table->choices($zone, array_keys($legal))),
            ))];
        }
        if ($s['phase'] === 'half') {
            return [new ActionDefinition('accept-half', 'Accept half-whist without playing'), new ActionDefinition('whist', 'Return the whist; accept full defence responsibility')];
        }
        $defenders = PreferansPlay::defenders($this);
        $actions = $s['phase'] === 'mode' ? [new ActionDefinition('open', 'Open both defender hands; control both'), new ActionDefinition('closed', 'Defend with private hands')]
            : [new ActionDefinition('whist', 'Whist'), new ActionDefinition('pass', 'Pass on whisting')];
        $half = count($this->setup->players) === 2 || ($s['phase'] === 'whist' ? $actor === $defenders[1] && $s['whists'][$defenders[0]] === 'pass'
            : $this->setup->options['gentleman'] && $actor === $defenders[0] && $s['excluded'] === '');
        if ($half && Contracts::quota($s['contract']) >= 2) {
            $actions[] = new ActionDefinition('half', 'Offer half-whist without playing');
        }

        return $actions;
    }

    protected function apply(string $actor, string $action, array $arguments): void
    {
        switch ($action) {
            case 'cut':
                PreferansDeal::cut($this, $arguments['count']);
                break;
            case 'deal':
                PreferansDeal::give($this);
                break;
            case 'next':
                PreferansDeal::prepare($this, true);
                break;
            case 'continue':
                $this->state['votes'] = [];
                break;
            case 'end':
                $this->state['votes'][] = $actor;
                if (count($this->state['votes']) === count($this->setup->players)) {
                    $this->state['ended_early'] = true;
                    $this->state['phase'] = 'finished';
                }
                break;
            case 'bid':
                PreferansPlay::bid($this, $actor, $arguments['contract']);
                break;
            case 'declare':
                PreferansPlay::declare($this, $arguments['contract'], $arguments['discard']);
                break;
            case 'play':
                PreferansPlay::play($this, $arguments['card']);
                break;
            case 'open':
            case 'closed':
                PreferansPlay::begin($this, $action === 'open');
                break;
            default:
                if ($this->state['phase'] === 'auction') {
                    PreferansPlay::bid($this, $actor, 'pass');
                } else {
                    PreferansPlay::whist($this, $actor, $action);
                }
        }
    }
}
