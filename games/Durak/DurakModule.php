<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\Durak;

use P5ych0\CardGames\Components\Dealer;
use P5ych0\CardGames\Game\Game;
use P5ych0\CardGames\Game\GameDefinition;
use P5ych0\CardGames\Game\GameModule;
use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Game\ModelIdentity;
use P5ych0\CardGames\Game\PlayerLimits;
use P5ych0\CardGames\Games\Common\Cards;
use P5ych0\CardGames\Games\Common\CardTable;
use P5ych0\CardGames\Games\Common\Seats;
use P5ych0\CardGames\Games\Common\State;
use P5ych0\CardGames\Input\Field;
use P5ych0\CardGames\Input\InputSchema;
use P5ych0\CardGames\Input\InputType;
use P5ych0\CardGames\Runtime\GameServices;
use P5ych0\CardGames\Runtime\ShuffleCatalog;

final readonly class DurakModule implements GameModule
{
    public function __construct(private bool $transfer = false, private ShuffleCatalog $shufflers = new ShuffleCatalog())
    {
    }

    public function definition(): GameDefinition
    {
        return new GameDefinition(
            new ModelIdentity($this->transfer ? 'durak-transfer' : 'durak', 'individual-durak', '1', 1, 'standard-pack'),
            $this->transfer ? 'Transfer Durak' : 'Throw-in Durak',
            new PlayerLimits(2, 6, 2),
            new InputSchema(
                new Field('cut', 'Optional house rule: cut before dealing', InputType::Boolean, default: false),
                new Field(
                    'dealer-order',
                    'Dealer replacement after each hand',
                    InputType::Choice,
                    default: 'loser',
                    choices: ['loser' => 'Previous loser; clockwise after a draw', 'clockwise' => 'Clockwise every hand']
                ),
                new Field('pack', 'Cards per pack', InputType::Choice, default: '36', choices: ['36' => '36', '52' => '52']),
                new Field('hands', 'Hands in the match', InputType::Integer, default: 1, minimum: 1, maximum: 50),
                new Field('attack-limit', 'Maximum attacks per bout', InputType::Integer, default: 6, minimum: 1, maximum: 6),
                new Field('first-bout-limit', 'Maximum attacks in the first bout', InputType::Integer, default: 6, minimum: 1, maximum: 6),
                new Field('throwers', 'Who may throw in', InputType::Choice, default: 'all', choices: ['all' => 'All opponents', 'neighbours' => 'Defender neighbours only']),
                ...($this->transfer ? [
                    new Field('transfer-first', 'Allow a transfer in the first bout', InputType::Boolean, default: true),
                ] : []),
            ),
            [
                'Dealer' => 'Personal shuffle choices; previous loser deals by default. Ordinary cutting is an optional house rule.',
                'Deal' => 'Six cards each; exposed trump stays at the bottom. Lowest held trump starts the first hand.',
                'Attack' => 'Matching table ranks; cap is also bounded by the defender hand at the start of defence.',
                'Defence' => 'Beat with a higher card of the same suit or a trump. Taking still permits further throw-ins.',
                'Transfer' => $this->transfer ? 'Before any cover, pass all attacks clockwise by adding cards of their rank.' : 'Transfers are disabled.',
                'Continuation' => 'Refill original attacker first, final defender last. A failed defender loses the next attack.',
                'Scoring' => 'One loss for the last player with cards; a simultaneous empty finish is a draw. Fewest losses wins a match.',
            ],
        );
    }

    public function validateSetup(GameSetup $setup): void
    {
        $this->definition()->players->requireCount(count($setup->players));
        $this->definition()->options->normalize($setup->options, false);
    }

    public function start(GameSetup $setup, GameServices $services): Game
    {
        $table = CardTable::unshuffled(Cards::pack((int) $setup->options['pack']), $this->zones($setup));
        $game = new DurakGame($setup, $services, $table, DurakRules::initial($setup, $this->transfer), new Dealer(Seats::ids($setup), $this->shufflers));
        (new DurakDeal($game))->prepare(false);

        return $game;
    }

    public function restore(GameSetup $setup, array $state, GameServices $services): Game
    {
        State::shape($state, ['table' => [], 'state' => [], 'dealer' => []]);
        $table = CardTable::restore($state['table'], Cards::pack((int) $setup->options['pack']), $this->zones($setup));
        $game = new DurakGame($setup, $services, $table, $state['state'], Dealer::restore($state['dealer'], Seats::ids($setup), $this->shufflers));
        DurakRules::validate($game, $this->transfer);

        return $game;
    }

    private function zones(GameSetup $setup): array
    {
        return [...array_map(Seats::hand(...), Seats::ids($setup)), 'attack', 'cover'];
    }
}
