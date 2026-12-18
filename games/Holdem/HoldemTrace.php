<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\Holdem;

use DomainException;
use InvalidArgumentException;
use P5ych0\CardGames\Games\Common\State;

final class HoldemTrace
{
    public static function replay(HoldemGame $game): BettingRound
    {
        $state = $game->state;
        State::require(array_is_list($state['actions']));
        $round = new BettingRound($state['before'], $state['button'], $game->setup->options);
        foreach ($state['actions'] as $event) {
            State::require(is_array($event));
            State::shape($event, ['street' => '', 'actor' => '', 'action' => '', 'total' => 0]);
            State::require($event['street'] === $round->snapshot()['street']);
            try {
                $round->act($event['actor'], $event['action'], $event['total']);
            } catch (DomainException $error) {
                throw new InvalidArgumentException('Invalid betting history.', previous: $error);
            }
        }

        return $round;
    }

    public static function validate(HoldemGame $game): void
    {
        $round = self::replay($game);
        foreach ($round->snapshot() as $key => $value) {
            if ($key !== 'chips' || $game->state['phase'] === 'betting') {
                State::require($value === $game->state[$key]);
            }
        }
        State::require($round->terminal() === ($game->state['phase'] !== 'betting'));
    }
}
