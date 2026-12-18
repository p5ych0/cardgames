<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\Holdem;

use InvalidArgumentException;
use P5ych0\CardGames\Components\Dealer;
use P5ych0\CardGames\Game\Game;
use P5ych0\CardGames\Game\GameDefinition;
use P5ych0\CardGames\Game\GameModule;
use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Game\ModelIdentity;
use P5ych0\CardGames\Game\PlayerLimits;
use P5ych0\CardGames\Game\SetupNormalizer;
use P5ych0\CardGames\Games\Common\Cards;
use P5ych0\CardGames\Games\Common\CardTable;
use P5ych0\CardGames\Games\Common\Seats;
use P5ych0\CardGames\Games\Common\State;
use P5ych0\CardGames\Input\Field;
use P5ych0\CardGames\Input\InputSchema;
use P5ych0\CardGames\Input\InputType;
use P5ych0\CardGames\Runtime\GameServices;
use P5ych0\CardGames\Runtime\ShuffleCatalog;

final class HoldemModule implements GameModule, SetupNormalizer
{
    public function __construct(private ShuffleCatalog $shufflers = new ShuffleCatalog())
    {
    }

    public function definition(): GameDefinition
    {
        return new GameDefinition(
            new ModelIdentity('holdem', 'no-limit-table', '1', 1, 'standard-52'),
            'No-Limit Texas Holdem',
            new PlayerLimits(2, 9, 2),
            new InputSchema(
                new Field(
                    'dealer',
                    'Who deals the physical cards',
                    InputType::Choice,
                    default: 'players',
                    choices: ['players' => 'Player on the button', 'house' => 'Automatic dealer']
                ),
                new Field('cut', 'Require a cut before dealing', InputType::Boolean, default: true),
                new Field('shuffle', 'Automatic dealer shuffle', InputType::Choice, default: array_key_first($this->shufflers->choices()), choices: $this->shufflers->choices()),
                new Field('stack', 'Starting chips per player', InputType::Integer, default: 1000, minimum: 2, maximum: 1000000),
                new Field('small-blind', 'Small blind', InputType::Integer, default: 5, minimum: 1, maximum: 50000),
                new Field('big-blind', 'Big blind', InputType::Integer, default: 10, minimum: 2, maximum: 100000),
                new Field('ante', 'Individual ante before blinds', InputType::Integer, default: 0, minimum: 0, maximum: 100000),
                new Field('hands', 'Maximum hands in the match', InputType::Integer, default: 10, minimum: 1, maximum: 200),
            ),
            [
                'Dealer' => 'The button player chooses a saved shuffle, or an automatic dealer uses the configured strategy. Optional cut before dealing.',
                'Cards' => 'Two private hole cards; flop, turn and river with one burn before each street; best five of seven.',
                'Betting' => 'Integer virtual chips, check/call/fold/raise-to/all-in. Short raises reopen only after a full cumulative raise.',
                'Pots' => 'Separate side pots, uncalled returns, tied shares and clockwise odd chips left of the button.',
                'Button' => 'Moving-button table: next funded seat each hand. Heads-up button posts small blind and acts first preflop.',
                'End' => 'Stop at the hand limit or one funded seat. Highest net chip gain wins; equal gains share rank.',
            ]
        );
    }

    public function validateSetup(GameSetup $setup): void
    {
        $this->definition()->players->requireCount(count($setup->players));
        if ($this->normalizeSetup($setup, false)->toArray() !== $setup->toArray()) {
            throw new InvalidArgumentException('Holdem requires a normalized immutable starting allocation.');
        }
    }

    public function normalizeSetup(GameSetup $setup, bool $defaults): GameSetup
    {
        return (new HoldemSetup())->normalize($setup, $this->definition()->options, $defaults);
    }

    public function start(GameSetup $setup, GameServices $services): Game
    {
        $table = CardTable::unshuffled(Cards::pack(52), $this->zones($setup));
        $game = new HoldemGame($setup, $services, $table, HoldemRules::initial($setup), new Dealer(Seats::ids($setup), $this->shufflers));
        (new HoldemDeal($game))->prepare(false);

        return $game;
    }

    public function restore(GameSetup $setup, array $state, GameServices $services): Game
    {
        State::shape($state, ['table' => [], 'state' => [], 'dealer' => []]);
        $game = new HoldemGame(
            $setup,
            $services,
            CardTable::restore($state['table'], Cards::pack(52), $this->zones($setup)),
            $state['state'],
            Dealer::restore($state['dealer'], Seats::ids($setup), $this->shufflers)
        );
        HoldemRules::validate($game);

        return $game;
    }

    private function zones(GameSetup $setup): array
    {
        return [...array_map(Seats::hand(...), Seats::ids($setup)), 'board'];
    }
}
