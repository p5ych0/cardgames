<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\Preferans;

use P5ych0\CardGames\Game\ActionDefinition;
use P5ych0\CardGames\Games\Common\Seats;
use P5ych0\CardGames\Games\Common\State;
use P5ych0\CardGames\Input\Field;
use P5ych0\CardGames\Input\InputSchema;
use P5ych0\CardGames\Input\InputType;

/** The sitting dealer gets the last decision, after both active defenders. */
final readonly class PreferansDealerWhist
{
    public function __construct(private PreferansGame $game)
    {
    }

    public function offer(string $resolution): void
    {
        $game = $this->game;
        if (count($game->setup->players) !== 4) {
            (new PreferansPlay($game))->finish($resolution);

            return;
        }
        $game->state['dealer_offer'] = $resolution;
        $game->state['phase'] = 'dealer-offer';
        $game->state['actor'] = $game->state['dealer'];
    }

    public function actions(): array
    {
        $actions = [new ActionDefinition('decline-whist', 'Decline the dealer whist')];
        if ($this->game->state['phase'] === 'dealer-offer') {
            $defenders = (new PreferansPlay($this->game))->defenders();
            $actions[] = new ActionDefinition('inspect-hand', 'Inspect one defender hand privately', new InputSchema(
                new Field('hand', 'Hand to inspect and take over', InputType::Choice, choices: array_combine($defenders, $defenders)),
            ));
        } else {
            $actions[] = new ActionDefinition('return-whist', 'Whist with this hand and accept defence liability');
        }

        return $actions;
    }

    public function act(string $action, array $arguments): void
    {
        $game = $this->game;
        $state = &$game->state;
        if ($action === 'inspect-hand') {
            $state['dealer_hand'] = $arguments['hand'];
            $state['phase'] = 'dealer-decision';
        } elseif ($action === 'decline-whist') {
            $state['whists'][$state['dealer']] = 'pass';
            (new PreferansPlay($game))->finish($state['dealer_offer']);
        } else {
            $state['whists'][$state['dealer']] = 'whist';
            if ($state['half_whister'] !== '') {
                $state['excluded'] = $state['half_whister'];
                $state['whists'][$state['half_whister']] = 'pass';
            }
            $state['phase'] = 'mode';
        }
    }

    public function validate(): void
    {
        $state = $this->game->state;
        $ids = Seats::ids($this->game->setup);
        $offer = in_array($state['phase'], ['dealer-offer', 'dealer-decision'], true);
        if ($state['dealer_offer'] === '') {
            State::require(!$offer && $state['dealer_hand'] === '');

            return;
        }
        State::require(count($ids) === 4 && Contracts::level($state['contract']) >= 6);
        State::require(in_array($state['dealer_offer'], ['half', 'unopposed'], true));
        State::require($state['dealer_hand'] === '' || in_array($state['dealer_hand'], (new PreferansPlay($this->game))->defenders(), true));
        foreach ((new PreferansPlay($this->game))->defenders() as $id) {
            State::require($state['whists'][$id] === ($state['half_whister'] === $id && $state['excluded'] === '' ? 'half' : 'pass'));
        }
        if ($offer) {
            State::require($state['actor'] === $state['dealer'] && $state['whists'][$state['dealer']] === '');
            State::require(($state['phase'] === 'dealer-offer') === ($state['dealer_hand'] === ''));
        } else {
            State::require(in_array($state['phase'], ['mode', 'play', 'between', 'finished'], true));
            State::require($state['whists'][$state['dealer']] === 'whist'
                || (in_array($state['phase'], ['between', 'finished'], true) && $state['whists'][$state['dealer']] === 'pass'));
        }
    }

    public static function validateRecord(array $record, array $ids): void
    {
        if ($record['dealer_offer'] === '') {
            State::require($record['dealer_hand'] === '');

            return;
        }
        State::require(count($ids) === 4 && Contracts::level($record['contract']) >= 6);
        State::require(in_array($record['dealer_offer'], ['half', 'unopposed'], true));
        State::require($record['dealer_hand'] === '' || in_array($record['dealer_hand'], array_diff($ids, [$record['dealer'], $record['declarer']]), true));
        State::require($record['whisters'] === [] || $record['whisters'] === [$record['dealer']]);
        $returned = $record['whisters'] !== [];
        State::require(!$returned || $record['dealer_hand'] !== '');
        State::require(($record['dealer_offer'] === 'half') === ($record['half_whister'] !== ''));
        if ($record['dealer_offer'] === 'half') {
            State::require(Contracts::quota($record['contract']) >= 2);
            State::require($record['excluded'] === ($returned ? $record['half_whister'] : ''));
        } else {
            State::require($record['excluded'] === '');
        }
        State::require($record['resolution'] === 'running'
            || $record['resolution'] === ($returned ? 'played' : $record['dealer_offer']));
    }

    /** Move the selected hand's score ownership without rewriting physical trick history. */
    public static function scoringRecord(array $record): array
    {
        if (($record['dealer_hand'] ?? '') !== '' && in_array($record['dealer'], $record['whisters'], true)) {
            $record['tricks'][$record['dealer']] = $record['tricks'][$record['dealer_hand']];
            $record['tricks'][$record['dealer_hand']] = 0;
        } else {
            $record['dealer_hand'] = '';
        }

        return $record;
    }
}
