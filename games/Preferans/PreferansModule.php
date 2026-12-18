<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\Preferans;

use Closure;
use InvalidArgumentException;
use P5ych0\CardDeck\Shufflers\ShuffleStrategy;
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
use P5ych0\CardGames\Runtime\RandomStream;
use P5ych0\CardGames\Runtime\ShuffleCatalog;

final readonly class PreferansModule implements GameModule
{
    private ShuffleCatalog $shufflers;

    /** @param (Closure(int, RandomStream): ShuffleStrategy)|null $shuffleFactory */
    public function __construct(private bool $leningrad = false, ?Closure $shuffleFactory = null, ?ShuffleCatalog $shufflers = null)
    {
        if ($shuffleFactory !== null && $shufflers !== null) {
            throw new InvalidArgumentException('Supply a shuffle catalog or a single factory, not both.');
        }
        $this->shufflers = $shufflers ?? new ShuffleCatalog($shuffleFactory === null ? [] : [
            'custom' => ['label' => 'Custom shuffle', 'factory' => $shuffleFactory],
        ]);
    }

    public function definition(): GameDefinition
    {
        return new GameDefinition(
            new ModelIdentity(
                $this->leningrad ? 'preferans-leningrad' : 'preferans-sochi',
                $this->leningrad ? 'leningrad' : 'sochi',
                '1',
                1,
                'standard-32'
            ),
            $this->leningrad ? 'Preferans - Leningrad' : 'Preferans - Sochi',
            new PlayerLimits(2, 4, 3),
            $this->options(),
            [
                'Table' => 'Two to four players, 32 cards. Two players use an open-defence dummy; with four the dealer sits out.',
                'Deal' => 'Dealer rotates and chooses or confirms a saved shuffle; previous seat cuts 4-28 cards; dealer deals pairs and a kitty after the first circuit.',
                'Auction' => 'Spades < clubs < diamonds < hearts < no trump; 6 through 10; first-call misere between 8NT and 9S; earlier-hand equal bids.',
                'Play' => 'Follow suit, otherwise trump if possible. Contracts, misere and all-pass hands have different objectives.',
                'Defence' => 'Whist/pass/half-whist, return of whist, open or closed lone defence; open whister controls both defender hands.',
                'Scoring' => $this->leningrad ? 'Doubled mountain/whist prices, half-responsible gentleman defence by default; no pool help.'
                    : 'Full-responsible greedy defence by default; pool help at ten whists per point, excess reduces the mountain.',
                'End' => 'Target aggregate pool, agreed hand limit or unanimous early settlement between hands. Exact fractional totals sum to zero.',
            ]
        );
    }

    private function options(): InputSchema
    {
        return new InputSchema(
            new Field('pool', 'Target pool per player', InputType::Integer, default: 20, minimum: 1, maximum: 500),
            new Field('hands', 'Agreed maximum hands before settlement', InputType::Integer, default: 50, minimum: 1, maximum: 200),
            new Field(
                'raspasy-progression',
                'Consecutive all-pass prices',
                InputType::Choice,
                default: 'arithmetic',
                choices: ['flat' => 'Constant', 'arithmetic' => '1, 2, 3 steps', 'geometric' => '1, 2, 4 steps']
            ),
            new Field('raspasy-limit', 'Maximum progression step', InputType::Integer, default: 3, minimum: 1, maximum: 3),
            new Field('amnesty', 'Subtract the smallest all-pass trick count', InputType::Boolean, default: true),
            new Field('exit-seven', 'Minimum seven after an all-pass hand', InputType::Boolean, default: false),
            new Field('misere-open', 'Expose defenders in misere', InputType::Boolean, default: true),
            new Field('dealer-kitty', 'Four-player dealer bonus for useful kitty cards', InputType::Boolean, default: false),
            new Field('gentleman', 'Share a lone whister payout when declarer fails', InputType::Boolean, default: $this->leningrad),
            new Field(
                'responsibility',
                'Whister shortfall liability',
                InputType::Choice,
                default: $this->leningrad ? 'half' : 'full',
                choices: ['full' => 'Full contract price', 'half' => 'Half contract price']
            ),
        );
    }

    public function validateSetup(GameSetup $setup): void
    {
        $this->definition()->players->requireCount(count($setup->players));
        $this->definition()->options->normalize($setup->options, false);
    }

    public function start(GameSetup $setup, GameServices $services): Game
    {
        $game = new PreferansGame(
            $setup,
            $services,
            CardTable::unshuffled(Cards::pack(32), $this->zones($setup)),
            PreferansState::initial($setup, $this->leningrad),
            $this->shufflers
        );
        (new PreferansDeal($game))->prepare(false);

        return $game;
    }

    public function restore(GameSetup $setup, array $state, GameServices $services): Game
    {
        State::shape($state, ['table' => [], 'state' => [], 'dealer' => []]);
        $game = new PreferansGame($setup, $services, CardTable::restore($state['table'], Cards::pack(32), $this->zones($setup)), $state['state'], $this->shufflers, Dealer::restore($state['dealer'], Seats::ids($setup), $this->shufflers));
        PreferansState::validate($game, $this->leningrad);

        return $game;
    }

    private function zones(GameSetup $setup): array
    {
        $ids = PreferansSeats::slots(Seats::ids($setup));

        return [...array_map(Seats::hand(...), $ids), ...array_map(static fn (string $id): string => 'won-' . $id, $ids),
            'kitty', 'discard', 'trick'];
    }
}
