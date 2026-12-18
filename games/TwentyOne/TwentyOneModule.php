<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\TwentyOne;

use InvalidArgumentException;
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

final readonly class TwentyOneModule implements GameModule
{
    public function __construct(private bool $blackjack = false, private ShuffleCatalog $shufflers = new ShuffleCatalog())
    {
    }

    public function definition(): GameDefinition
    {
        $options = $this->options();

        return new GameDefinition(
            new ModelIdentity(
                $this->blackjack ? 'blackjack' : 'ochko',
                'banked-twenty-one',
                '1',
                1,
                $this->blackjack ? 'standard-52-shoe' : 'standard-36'
            ),
            $this->blackjack ? 'Blackjack' : 'Ochko (21)',
            $this->blackjack ? new PlayerLimits(1, 7, 1) : new PlayerLimits(2, 6, 2),
            new InputSchema(...$options),
            [
                'Preparation' => 'The banker chooses a saved shuffle; the automatic house uses its configured strategy. Optional participant cut before betting.',
                'Cards' => $this->blackjack ? '52-card packs; faces 10; ace 1/11. Two cards initially.' : '36 cards; J=2, Q=3, K=4, ace=11 by default. One card initially.',
                'Bank' => $this->blackjack ? 'Automatic house, US hole-card peek, configurable soft 17.' : 'First seat banks initially; human bank draws after the other players.',
                'Stakes' => 'Virtual chips only. Every stake reserves bank liability. Balances use exact half-chip units.',
                'Payouts' => $this->blackjack ? 'Blackjack 3:2, normal win 1:1, tie pushes, insurance 2:1, late surrender loses half.' : 'Wins pay 1:1; golden aces, immediate 21 and ties are explicit table options.',
                'Splits' => $this->blackjack ? 'Up to the configured hand count; split aces receive one card, cannot resplit, and cannot make blackjack.' : 'No splitting, doubling or insurance.',
                'Continuation' => 'Blackjack keeps a shoe until the cut card or safe round capacity requires a shuffle; Ochko reshuffles each round. Stop at the round limit or insufficient funds.',
            ]
        );
    }

    private function options(): array
    {
        $options = [new Field('cut', 'Require a cut before the round', InputType::Boolean, default: true),
            new Field('bank-policy', 'Minimum bank coverage policy', InputType::Choice, default: 'first_come',
                choices: ['first_come' => 'First come, first served', 'reserve_minimum_for_pending_seats' => 'Protect each pending seat minimum']),
            new Field('stack', 'Initial chips per player', InputType::Integer, default: 1000, minimum: 2, maximum: 1000000),
            new Field('hands', 'Number of rounds', InputType::Integer, default: 10, minimum: 1, maximum: 50),
            new Field('min-bet', 'Minimum whole-chip stake', InputType::Integer, default: 1, minimum: 1, maximum: 10000),
            new Field('max-bet', 'Maximum whole-chip stake', InputType::Integer, default: 100, minimum: 1, maximum: 100000)];

        return [...$options, ...($this->blackjack ? $this->blackjackOptions() : $this->ochkoOptions())];
    }

    private function blackjackOptions(): array
    {
        return [
                new Field('continuous-shoe', 'Keep the shoe between rounds', InputType::Boolean, default: true),
                new Field('penetration', 'Cut card at percentage of shoe dealt', InputType::Integer, default: 75, minimum: 1, maximum: 95),
                new Field('shuffle', 'House shuffle', InputType::Choice, default: array_key_first($this->shufflers->choices()), choices: $this->shufflers->choices()),
                new Field('bank', 'Finite house capital in chips', InputType::Integer, default: 100000, minimum: 2, maximum: 10000000),
                new Field('decks', 'Packs in the shoe', InputType::Integer, default: 6, minimum: 1, maximum: 8),
                new Field('hit-soft-17', 'Dealer hits soft 17', InputType::Boolean, default: false),
                new Field('max-split-hands', 'Maximum hands per player', InputType::Integer, default: 4, minimum: 1, maximum: 4),
                new Field('double-after-split', 'Allow doubling after splitting', InputType::Boolean, default: true),
                new Field('split-tens', 'Split different ten-value ranks', InputType::Boolean, default: true),
                new Field('surrender', 'Allow late surrender', InputType::Boolean, default: true),
                new Field('insurance', 'Offer half-stake insurance against an ace', InputType::Boolean, default: true),
        ];
    }

    private function ochkoOptions(): array
    {
        return [
                new Field('ace-low', 'Treat a busting ace as one', InputType::Boolean, default: false),
                new Field('golden-aces', 'Two aces win immediately', InputType::Boolean, default: true),
                new Field('instant-21', 'Player 21 wins before the bank draws', InputType::Boolean, default: true),
                new Field('ties', 'Equal totals', InputType::Choice, default: 'bank', choices: ['bank' => 'Bank wins', 'push' => 'Return stake']),
                new Field('rotate-bank', 'Rotate the human banker after every round', InputType::Boolean, default: true),
        ];
    }

    public function validateSetup(GameSetup $setup): void
    {
        $this->definition()->players->requireCount(count($setup->players));
        $this->definition()->options->normalize($setup->options, false);
        $options = $setup->options;
        if ($options['min-bet'] > $options['max-bet'] || $options['min-bet'] > $options['stack']
            || ($this->blackjack && (2 * $options['bank'] < 3 * $options['min-bet']
                || 340 * $options['decks'] <= 31 * (count($setup->players) * $options['max-split-hands'] + 1)))
        ) {
            throw new InvalidArgumentException('Invalid stakes or insufficient shoe capacity for the table and split limit.');
        }
        (new BankCoverage($setup, $this->blackjack))->validateSetup();
    }

    public function start(GameSetup $setup, GameServices $services): Game
    {
        $table = CardTable::unshuffled($this->cards($setup), $this->zones($setup));
        $game = new TwentyOneGame($setup, $services, $table, BankingState::initial($setup, $this->blackjack), new Dealer(Seats::ids($setup), $this->shufflers));
        (new BankingPlay($game))->round(false);

        return $game;
    }

    public function restore(GameSetup $setup, array $state, GameServices $services): Game
    {
        State::shape($state, ['table' => [], 'state' => [], 'dealer' => []]);
        $game = new TwentyOneGame($setup, $services, CardTable::restore($state['table'], $this->cards($setup), $this->zones($setup)), $state['state'], Dealer::restore($state['dealer'], Seats::ids($setup), $this->shufflers));
        BankingState::validate($game, $this->blackjack);

        return $game;
    }

    private function cards(GameSetup $setup): array
    {
        return Cards::pack($this->blackjack ? 52 : 36, $this->blackjack ? $setup->options['decks'] : 1);
    }

    private function zones(GameSetup $setup): array
    {
        $zones = ['dealer'];
        foreach (Seats::ids($setup) as $id) {
            for ($index = 0; $index < ($setup->options['max-split-hands'] ?? 1); ++$index) {
                $zones[] = Seats::hand($id) . '-' . $index;
            }
        }

        return $zones;
    }
}
