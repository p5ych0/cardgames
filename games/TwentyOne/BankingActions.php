<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\TwentyOne;

use P5ych0\CardGames\Game\ActionDefinition;
use P5ych0\CardGames\Games\Common\Cards;
use P5ych0\CardGames\Input\Field;
use P5ych0\CardGames\Input\InputSchema;
use P5ych0\CardGames\Input\InputType;

final class BankingActions
{
    public static function forPlayer(TwentyOneGame $game, string $actor): array
    {
        $phase = $game->state['phase'];
        if ($phase === 'between') {
            return [new ActionDefinition('next', 'Start the next round')];
        }
        if ($phase === 'finished' || $actor !== $game->state['actor']) {
            return [];
        }

        return match ($phase) {
            'betting' => self::betting($game, $actor),
            'insurance' => self::insurance($game, $actor),
            default => self::play($game, $actor),
        };
    }

    private static function betting(TwentyOneGame $game, string $actor): array
    {
        return [new ActionDefinition('bet', 'Place a whole-chip stake', new InputSchema(new Field(
            'amount',
            'Stake in chips',
            InputType::Integer,
            minimum: $game->setup->options['min-bet'],
            maximum: (new BankingMoney($game))->maximum($actor)
        ))),
            new ActionDefinition('sit-out', 'Sit out this round')];
    }

    private static function insurance(TwentyOneGame $game, string $actor): array
    {
        $state = $game->state;
        $bet = intdiv($state['hands'][$actor][0]['bet'], 2);
        $actions = [new ActionDefinition('decline', 'Decline insurance')];
        if ((new BankingMoney($game))->affordable($actor, $bet, 2 * $bet)) {
            $actions[] = new ActionDefinition('insure', 'Insure for ' . BankingView::chips($bet));
        }

        return $actions;
    }

    private static function play(TwentyOneGame $game, string $actor): array
    {
        $state = $game->state;
        $actions = [new ActionDefinition('hit', 'Draw one card'), new ActionDefinition('stand', 'Stand')];
        if ($state['phase'] === 'bank' || !$state['blackjack']) {
            return $actions;
        }
        $hand = $state['hands'][$actor][$state['hand_index']];
        $cards = $game->table->codes($hand['zone']);
        if (count($cards) !== 2) {
            return $actions;
        }
        $funded = (new BankingMoney($game))->affordable($actor, $hand['bet'], $hand['bet']);
        if ($funded && (!$hand['split'] || $game->setup->options['double-after-split'])) {
            $actions[] = new ActionDefinition('double', 'Double the stake; receive exactly one card');
        }
        $ranks = array_map(Cards::rank(...), $cards);
        $pair = $ranks[0] === $ranks[1] || ($game->setup->options['split-tens'] && min($ranks) >= 10 && max($ranks) <= 13);
        if ($funded && $pair && !$hand['aces'] && count($state['hands'][$actor]) < $game->setup->options['max-split-hands']) {
            $actions[] = new ActionDefinition('split', 'Split into separately staked hands');
        }
        if (!$hand['split'] && $game->setup->options['surrender']) {
            $actions[] = new ActionDefinition('surrender', 'Late surrender; lose half the stake');
        }

        return $actions;
    }
}
