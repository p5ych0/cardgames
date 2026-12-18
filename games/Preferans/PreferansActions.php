<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\Preferans;

use P5ych0\CardGames\Game\ActionDefinition;
use P5ych0\CardGames\Games\Common\Seats;
use P5ych0\CardGames\Input\Field;
use P5ych0\CardGames\Input\InputSchema;
use P5ych0\CardGames\Input\InputType;

final class PreferansActions
{
    public static function forPlayer(PreferansGame $game, string $actor): array
    {
        $state = $game->state;
        if ($state['phase'] === 'between') {
            return self::between($state, $actor);
        }
        if ($state['phase'] === 'finished' || $state['actor'] !== $actor) {
            return [];
        }

        return match ($state['phase']) {
            'shuffle' => self::shuffle($game, $actor),
            'cut' => [new ActionDefinition('cut', 'Move a top packet to the bottom', new InputSchema(
                new Field('count', 'Number of cards to cut', InputType::Integer, minimum: 4, maximum: 28),
            ))],
            'deal' => [new ActionDefinition('deal', 'Deal five circuits of pairs and a two-card kitty')],
            'dealer-offer', 'dealer-decision' => (new PreferansDealerWhist($game))->actions(),
            'auction' => self::auction($game),
            'declare' => self::declare($game, $actor),
            'play' => self::play($game),
            'half' => [new ActionDefinition('accept-half', 'Accept half-whist without playing'),
                new ActionDefinition('whist', 'Return the whist; accept full defence responsibility')],
            default => self::defence($game, $actor),
        };
    }

    private static function between(array $state, string $actor): array
    {
        $actions = [$state['votes'] === []
            ? new ActionDefinition('next', 'Prepare the next hand')
            : new ActionDefinition('continue', 'Decline early settlement and continue')];
        if (!in_array($actor, $state['votes'], true)) {
            $actions[] = new ActionDefinition('end', 'Agree to settle now (requires every participant)');
        }

        return $actions;
    }

    private static function shuffle(PreferansGame $game, string $actor): array
    {
        $actions = [];
        $previous = $game->state['shuffle_choices'][$actor];
        if ($previous !== '') {
            $actions[] = new ActionDefinition('keep-shuffle', 'Keep ' . $game->shufflers->choices()[$previous]);
        }
        $actions[] = new ActionDefinition('shuffle', 'Choose a shuffle and shuffle the pack', new InputSchema(
            new Field('type', 'Shuffle type', InputType::Choice, choices: $game->shufflers->choices()),
        ));

        return $actions;
    }

    private static function auction(PreferansGame $game): array
    {
        $bidders = PreferansSeats::bidders(Seats::ids($game->setup), $game->state['dealer']);
        $choices = Auction::choices((new PreferansPlay($game))->auction(), $bidders, $bidders[0], (new PreferansPlay($game))->minimum());
        $actions = [new ActionDefinition('pass', 'Pass for the rest of this auction')];
        if ($choices !== []) {
            $actions[] = new ActionDefinition('bid', 'Bid a contract', new InputSchema(
                new Field('contract', 'Bid', InputType::Choice, choices: $choices),
            ));
        }

        return $actions;
    }

    private static function declare(PreferansGame $game, string $actor): array
    {
        $auction = (new PreferansPlay($game))->auction();
        $bid = array_keys(Contracts::all())[$auction['high']];
        $choices = array_filter(Contracts::all(), static fn (string $contract): bool => $bid === 'misere'
            ? $contract === 'misere'
            : $contract !== 'misere' && Contracts::index($contract) >= $auction['high'], ARRAY_FILTER_USE_KEY);

        return [new ActionDefinition('declare', 'Discard two cards and declare the contract', new InputSchema(
            new Field(
                'discard',
                'Private discard',
                InputType::Choices,
                minimum: 2,
                maximum: 2,
                choices: $game->table->choices(Seats::hand($actor))
            ),
            new Field('contract', 'Final contract', InputType::Choice, choices: $choices),
        ))];
    }

    private static function play(PreferansGame $game): array
    {
        $zone = Seats::hand($game->state['turn']);
        $hand = array_combine($game->table->ids($zone), $game->table->codes($zone));
        $played = array_map($game->table->code(...), $game->state['trick']);
        $legal = Tricks::legal($hand, $played, (new PreferansPlay($game))->forced(), Contracts::trump($game->state['contract']));

        return [new ActionDefinition('play', 'Play from ' . $game->state['turn'] . ' hand', new InputSchema(
            new Field('card', 'Legal card', InputType::Choice, choices: $game->table->choices($zone, array_keys($legal))),
        ))];
    }

    private static function defence(PreferansGame $game, string $actor): array
    {
        $state = $game->state;
        $defenders = (new PreferansPlay($game))->defenders();
        $actions = $state['phase'] === 'mode'
            ? [new ActionDefinition('open', 'Open both defender hands; control both'),
                new ActionDefinition('closed', 'Defend with private hands')]
            : [new ActionDefinition('whist', 'Whist'), new ActionDefinition('pass', 'Pass on whisting')];
        $secondDefenderAfterPass = $actor === ($defenders[1] ?? '') && $state['whists'][$defenders[0]] === 'pass';
        $gentlemanOffer = $game->setup->options['gentleman'] && $actor === $defenders[0] && $state['excluded'] === '' && $state['dealer_offer'] === '';
        $mayOfferHalf = count($game->setup->players) === 2
            || ($state['phase'] === 'whist' ? $secondDefenderAfterPass : $gentlemanOffer);
        if ($mayOfferHalf && Contracts::quota($state['contract']) >= 2) {
            $actions[] = new ActionDefinition('half', 'Offer half-whist without playing');
        }

        return $actions;
    }
}
