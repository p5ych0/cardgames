# Deterministic deals, cuts and moves

A seeded `RandomStream` reproduces a random sequence. A fixed shuffler instead
prescribes the exact cards, making a rule scenario readable independently of a
seed or shuffle implementation. The default registered games still use the
session's random stream. Fixed orders belong in a trusted test registry.

## Select a shuffler for each Preferans hand

```php
use P5ych0\CardDeck\Shufflers\ShuffleStrategy;
use P5ych0\CardGames\Game\GameCommand;
use P5ych0\CardGames\Game\GameRegistry;
use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Games\Preferans\PreferansModule;
use P5ych0\CardGames\Runtime\OrderedShuffle;
use P5ych0\CardGames\Runtime\RandomStream;

$orders = [1 => range(0, 31), 2 => range(31, 0)];
$factory = static fn (int $hand, RandomStream $random): ShuffleStrategy
    => new OrderedShuffle($orders[$hand]);
$registry = new GameRegistry([
    new PreferansModule(shuffleFactory: $factory),
    new PreferansModule(leningrad: true, shuffleFactory: $factory),
]);
$session = $registry->start('preferans-sochi', GameSetup::numbered(4, ['hands' => 2]));
$session->act(new GameCommand('p4', 'shuffle', 0, ['type' => 'custom']));
$session->act(new GameCommand('p3', 'cut', 1, ['count' => 4]));
$session->act(new GameCommand('p4', 'deal', 2));
```

The factory receives the one-based hand number and the candidate's random stream.
It can return any `ShuffleStrategy`, including a different strategy on each hand.
Preferans calls it once when the dealer selects `custom` (or confirms that saved choice), before the mandatory cut. Rendering,
cutting, dealing and checkpoint restoration do not call it. A failing action may
be retried, so the factory must derive its result from its arguments and immutable
configuration. Do not advance an external queue or mutable deal counter. A random
strategy must use the supplied stream, so a failed action also rolls back its
random draws. No factory or executable PHP is deserialized from a checkpoint.

Register the same factory and immutable scenario data when loading a scripted
session in another process. The checkpoint preserves the current stock, cut,
deal, private zones, actions and random stream; configuration selects future
shuffles. A registry with different factory configuration can change future hands.
`JsonSessionStore` works with the test registry exactly as with the normal one.

All bundled game modules accept a `ShuffleCatalog` containing named custom factories.
See [dealer policies and registration](DEALING.md) for player and automatic dealers.
The single `PreferansModule::shuffleFactory` convenience argument registers the
`custom` choice; supplying both it and a catalog is rejected.

## Top-first order and physical IDs

`OrderedShuffle` takes deck-local integer IDs, with the first ID drawn first.
Every stock card must appear exactly once. Missing, extra, duplicate and noninteger
IDs are rejected. Repeated card faces are safe because their physical copies have
different IDs. The adapter reverses this list for CardDeck's bottom-to-top stock.

A cut of `k` moves the first `k` top-first cards to the bottom, preserving order
within both packets. For the example's first hand, the post-cut order is
`4..31, 0..3`. Five rounds of two-card packets produce:

| Destination | IDs in received order |
| --- | --- |
| p1 | 4, 5, 12, 13, 18, 19, 24, 25, 30, 31 |
| p2 | 6, 7, 14, 15, 20, 21, 26, 27, 0, 1 |
| p3 | 8, 9, 16, 17, 22, 23, 28, 29, 2, 3 |
| Kitty | 10, 11 |
| p4, the dealer | None |

To prescribe hands by card codes, map each desired code to its catalog ID, arrange
the cards in packet order, and rotate the desired post-cut order right by `k`
before constructing the shuffler. `PreferansScenario::order()` demonstrates this
for the unique 32-card catalog. For multi-pack games use physical IDs rather than
an ambiguous code-to-ID map. Standard ten-card codes use `+`, for example `S+`.

## Executable scenarios

The normal Docker Compose gate includes all of these tests:

| Test | Verified behavior |
| --- | --- |
| `PreferansScriptTest::testExactCutDealMovesTenTricksAndSettlement` | Prescribed hands and discard, named card moves, ten known winners and exact Sochi/Leningrad totals for 2/3/4 players |
| `PreferansScriptTest::testFourPlayerKittyCardsWinFirstTwoRaspasyTricksForDealer` | Both kitty aces win for the dealer; third-trick leadership and scoring |
| `PreferansDealTest::testExactPacketPositionsAndDifferentNextShuffleSurviveFileCheckpoints` | Save between cut/deal, reopen with a fresh registry, exact packet positions, rotating roles, another shuffle and cut |
| `PreferansDealTest::testFailingNextShufflerRollsBackCardsHistoryAndRandomness` | Rejected shuffle selection leaves the prepared hand, preferences, cards and random stream unchanged |
| `PreferansCheckpointTest` | Invalid role/distribution/visibility changes rejected; different strategy classes per hand; no shuffle during restore/view |
| `PreferansPlayersTest` | Complete rotating matches, dummy control/privacy, two-card all-pass tricks and unanimous settlement |

Their source is in [`tests/Games/Preferans`](../tests/Games/Preferans).
`OrderedShuffleTest` separately verifies duplicate faces and invalid permutations.
Run `bash scripts/check.sh`, or `bash scripts/coverage.sh` for the PCOV report.
The terminal integration also exercises persisted cut/deal/auction commands at
all three supported table sizes.

Game checkpoints and scenario stock orders contain private information. Public
views show only the relevant hand, cut count, roles and exposed cards; they never
publish the complete deal order or random-stream checkpoint.
