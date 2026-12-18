<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Fixtures;

use P5ych0\CardDeck\Cards\Card;
use P5ych0\CardDeck\Deck;
use P5ych0\CardGames\Components\ChipLedger;
use P5ych0\CardGames\Game\Game;
use P5ych0\CardGames\Game\GameDefinition;
use P5ych0\CardGames\Game\GameModule;
use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Game\ModelIdentity;
use P5ych0\CardGames\Game\PlayerLimits;
use P5ych0\CardGames\Games\Common\State;
use P5ych0\CardGames\Runtime\GameServices;

final class ResourceModule implements GameModule
{
    public function definition(): GameDefinition
    {
        return new GameDefinition(
            new ModelIdentity('resources', 'cards-dice-chips', '1', 1, 'custom-spells'),
            'Resource composition fixture',
            new PlayerLimits(1, 1, 1)
        );
    }

    public function validateSetup(GameSetup $setup): void
    {
        $this->definition()->players->requireCount(count($setup->players));
        $this->definition()->options->normalize($setup->options);
    }

    public function start(GameSetup $setup, GameServices $services): Game
    {
        return new ResourceGame(
            $setup,
            $services,
            Deck::from([new Card('fire', 'Fire'), new Card('ice', 'Ice'), new Card('wind', 'Wind')]),
            new ChipLedger(['energy' => 6, 'spent' => 0]),
            []
        );
    }

    public function restore(GameSetup $setup, array $state, GameServices $services): Game
    {
        State::shape($state, ['deck' => [], 'chips' => [], 'rolls' => []]);
        $deck = Deck::restore($state['deck']);
        $chips = new ChipLedger($state['chips']);
        State::require(array_is_list($state['rolls']) && count($state['rolls']) <= 3);
        State::require(count($deck->inPlay()) === count($state['rolls']) && $deck->count() + count($state['rolls']) === 3);
        State::require($chips->total() === 6 && $chips->balance('energy') === 6 - 2 * count($state['rolls']));
        foreach ($state['rolls'] as $roll) {
            State::require(is_array($roll) && array_is_list($roll) && count($roll) === 2);
            foreach ($roll as $value) {
                State::integer($value, 1, 6);
            }
        }

        return new ResourceGame($setup, $services, $deck, $chips, $state['rolls']);
    }
}
