# Adding a terminal game

## Module boundary

The host accepts trusted model objects. Implement the two interfaces without
modifying the console router, session store or CardDeck:

1. **Describe the model.** `GameModule::definition()` returns a
   [GameDefinition](../src/Game/GameDefinition.php) with a
   [ModelIdentity](../src/Game/ModelIdentity.php), title,
   [PlayerLimits](../src/Game/PlayerLimits.php), setup
   [InputSchema](../src/Input/InputSchema.php), readable rule descriptions and
   required adapter capabilities. Model IDs are 1-32 lowercase ASCII characters,
   beginning with a letter; digits, underscores and hyphens may follow.
2. **Validate setup.** `validateSetup(GameSetup)` checks teams, variants, catalog
   composition and dependencies between settings. The registry checks the roster,
   count and typed fields first, then calls this method before allocating random
   state. Declare defaults in the schema. It receives normalized values.
3. **Construct or restore.** `start(GameSetup, GameServices)` creates a `Game`.
   `restore(GameSetup, array, GameServices)` validates and reconstructs its private
   state. It must not consume randomness, advance timers or apply pending effects.
   The host verifies that restore leaves the random stream unchanged and validates
   the initial game through the same restore path.
4. **Project and act.** Implement [Game](../src/Game/Game.php).
   `view(Viewer)` returns a [GameView](../src/Game/GameView.php) for that viewer.
   `act(GameCommand)` enforces current eligibility and rules; `snapshot()` returns
   every private fact needed for continuation. The actor, action ID, expected
   revision and typed arguments are explicit command fields.
5. **Register and test.** Add the model object to the array passed to `GameRegistry`
   in [config/games.php](../config/games.php). A separately installed Composer
   package works the same way. Add legal/illegal transition, visibility, setup,
   compatibility and checkpoint continuation tests. Run the README's Docker checks.

Use [TrainerModule::definition()](../examples/Trainer/TrainerModule.php) and
[TrainerGame::act()](../examples/Trainer/TrainerGame.php) as production examples.
The more varied [CouncilModule](../tests/Fixtures/CouncilModule.php) and
[DraftModule](../tests/Fixtures/DraftModule.php) are test fixtures, not published
game implementations. Their conformance tests demonstrate team-specific roles,
interrupt windows, hidden commitments, unequal dealing and cooperative results.

## Participants, phases and results

For production examples beyond the trainer, see the modules under `games/` and
the [bundled profile guide](BUNDLED-GAMES.md). The
[resource composition guide](COMPOSING-RESOURCES.md) covers cards, chips, dice and
adapters for independently packaged components.

`GameSetup` carries an ordered roster of immutable `Player` values and typed
options. IDs are stable throughout the session; names, controller labels and
optional team IDs are metadata. The host does not execute a controller or infer
team rules. The CLI supplies numbered participants; the PHP API can supply
arbitrary named participants and teams. Adding new registered participant IDs to
an existing session is not part of this protocol. Models can track elimination,
active seats, role changes and control policies within the registered roster.

`Viewer(null)` means spectator. A participant view may expose that viewer's own
hand, other hands, or opaque card slots as the rules require. Return only available
`ActionDefinition` objects for that viewer. Several actors may have actions at
once; a model can collect private commitments or implement interrupt priority.
The host does not impose a single current player or a direction of play.

Use a model-defined phase ID plus `GameStatus::Active`, `Waiting`, `Paused`,
`Finished` or `Aborted`. A waiting participant may have no action; a round boundary
may expose continuation actions. A terminal view must have a `GameResult` and no
actions. Pausing, resuming, resigning and continuing after a hand are ordinary
model-defined actions. Quitting the terminal is separate.

`Score` has a subject, label, scope and named `ScoreValue` components. Use integer
numerators and positive denominators for exact values. Models do all arithmetic,
including overflow handling, ranking and tie breaking. `GameResult` can declare
winners, losers, ordered tied groups and recipients of several award pools. A
subject may be a player, team or shared group. The renderer preserves model order;
it does not calculate a winner from the largest score.

## Custom rules and intermediate scoring

A custom game is executable PHP implementing `GameModule` and `Game`, optionally
with its own collaborators such as a scoring policy or card catalog. It can come
from a separate Composer package. Register its module object in `GameRegistry`;
the console, session and storage classes require no game-specific changes.
`GameDefinition::$rules` contains readable descriptions for `info`, not formulas
interpreted by the host. Implement the actual rules in your model's `act()`,
`start()`, `restore()` and `view()` methods.

The model decides when a score is provisional, when it becomes committed, what
carries into the next round, and which additional calculations happen at the end.
Keep settled scores, relevant history and pending calculations in the model
snapshot. Expose as many `Score` rows as needed in `GameView::$scores` while the
game is active or waiting; use scopes such as `turn`, `round-1` and `match`.
Components can distinguish base points, penalties, bonuses and totals. Filter
these rows for the viewer just as you filter hidden cards. The host neither sums
rows from different scopes nor applies a shared scoring formula.

[ScoringModule::definition()](../tests/Fixtures/ScoringModule.php) and
[ScoringGame::act()](../tests/Fixtures/ScoringGame.php) form a focused executable
example. Its private [ScoringRules](../tests/Fixtures/ScoringRules.php) helper
performs every calculation:

| Boundary | This example's custom rule |
| --- | --- |
| Each turn | Provisional score is `(gain * factor - 2 * penalty) / 2`; nothing is banked yet |
| Round settlement | Gains of at least four receive a `3/2` bonus; the round is banked once |
| Between rounds | Preserve each settled round and accumulate only committed totals |
| Match finalization | Add `5/2` only for a participant who never took a penalty |
| Result | Lowest final score wins; equal totals use the last round, then permit a shared victory |

These rules are examples, not host conventions. A different model may calculate
scores on card play, trick completion, claims, contracts or any other rule event.
It may use teams, shared objectives, several awards, alternative formulas and
its own tie-break sequence. Intermediate calculation does not require finishing
the match: keep a nonterminal status and expose the model's continuation actions.

[ScoringConformanceTest](../tests/Games/ScoringConformanceTest.php) runs this model
through the normal registry, session, private JSON store and console. It checks
negative fractions, configurable formulas, intermediate displays, round bonuses,
cumulative values, final-only adjustments, lowest-score victory, tie breaks,
shared results and restoration at every decision boundary. Repeated settlement
and tampered score caches are rejected; restoring or viewing does not apply an
award twice.

## Typed decisions and terminal input

Each `ActionDefinition` supplies an `InputSchema` of `Field` objects. Supported
input types are text, integer, boolean, choice and multiple choices. Fields carry
labels, required/default values, bounds and public choice labels. Bounds apply to
integer values, Unicode text length or selection count. Multiple choices must be
unique. Setup defaults are saved; restoring a snapshot does not fill missing
saved defaults or silently change its setup.

Choices are generated from the current viewer's permitted knowledge. Use opaque
slot references when the face or identity is hidden. References may be scoped to
a revision; do not expose private IDs just to let the user choose something.
Complex decisions can use several actions/phases instead of enumerating every
possible card combination in one schema.

The native API supplies typed values (`3`, `true`, `['slot1', 'slot2']`). The CLI
decodes strings, including comma-separated multiple choices and boolean
`true/false`, `yes/no`, `1/0`. Interactive input offers the same schema and retries
invalid values. `/cancel` or EOF discards the entire pending action and detaches.
A blank prompt uses the default or skips an optional field; CLI `--field=` passes
an explicitly empty value.

`q` and `quit` are reserved action IDs. Setup fields cannot be named `game`,
`players`, `as` or `revision`; action fields cannot be `as` or `revision`.
Choice IDs cannot contain commas, surrounding whitespace or the reserved
`/cancel` value. Shared identifiers start with an ASCII letter and contain at
most 64 letters, digits, underscores or hyphens.

## Use the PHP host

```php
use P5ych0\CardGames\Examples\Trainer\TrainerModule;
use P5ych0\CardGames\Game\GameCommand;
use P5ych0\CardGames\Game\GameRegistry;
use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Game\Player;
use P5ych0\CardGames\Game\Viewer;

$registry = new GameRegistry([new TrainerModule()]);
$setup = new GameSetup([
    new Player('ada', 'Ada'),
    new Player('lin', 'Lin'),
    new Player('sam', 'Sam'),
], ['hands' => 2]);
$session = $registry->start('trainer', $setup);
$session->act(new GameCommand('ada', 'deal', $session->revision()));
$privateView = $session->view(new Viewer('ada'));
$publicView = $session->view(new Viewer());
$restored = $registry->restore($session->snapshot());
```

These calls operate in memory. Use `JsonSessionStore::create()` and `update()` to
persist a session. Submit the command inside the store's update callback so it is
checked against the latest state under the file lock. Never automatically retry
an old decision against a newer revision. An original retry is rejected; a newly
submitted command with the current revision is a new intent, not deduplication by
payload or request ID.

## Custom cards and deck composition

CardDeck's [public API and examples](https://github.com/p5ych0/carddeck#readme) are
the source of truth for card operations. A `Card` describes a card type; a
`CardInstance` identifies an individual physical copy.

- Build standard packs with `StandardDeck`, or custom cards with `Card` and
  `Deck::from()`. A card has a stable type code, a name and an optional symbol.
- Keep rule data such as cost, damage, effects or artwork in the game's catalog,
  keyed by `Card::code`. Validate catalog references when restoring a session.
- Use `CardSet::repeat()` to combine several identical packs, and
  `CardSet::combine()` to mix standard and custom sets. Identical card definitions
  still become separate physical instances.
- Choose a `ShuffleStrategy` for each new deal. A module can provide its own
  implementation. Use `StreamShuffle($services->random)` when the
  strategy needs the host's private stream. A custom strategy may use the same
  stream, no randomness, or its own explicitly checkpointed source.
- Use `Deck::add()` or `Deal::add()` to introduce cards during play. Use
  `Deck::transferTo()`, `Deal::transferTo()` and `Deal::receiveFrom()` to move
  instances between owned piles or deals.

The returned target handle is the current owner-specific handle after a transfer.
Its local `id` can change; the old source handle is no longer valid. Use
`CardInstance::physicalId` for per-copy metadata that must survive transfers and
restores. Do not use a local deck ID as a game-wide identity.

## A coherent game checkpoint

A game with a supply deck, draw deck, discard pile and player hands must save all
of them, along with its phase, counters and card metadata, in one module snapshot.
Restore each CardDeck snapshot, then validate cross-deck ownership and the rest of
the game rules. The store wraps this state in one session envelope and commits it
with one atomic replacement. Saving each deck to a different file would lose that
transaction boundary.

`Session::act()` applies commands to a detached candidate, validates its resulting
snapshot through the module's restore method, and commits state, randomness and
revision only on success. `Session::view()` projects from a detached copy. The
store also leaves the previous file untouched if an action or encoding fails.
Models used directly without `Session` must provide their own atomicity policy.

All persistent state must be plain JSON-compatible values in the snapshot.
External side effects, static/global mutation, shared objects and external random
sources are outside the host's rollback boundary. Do not send messages, write
other files or mutate an external service inside an action or projection. Queue
any future external effects in model state for a separately designed adapter.

Always build the player view from an explicit allowlist. Full deck snapshots,
physical IDs, hidden hands, the talon and future stock order belong only in private
state. A future multiplayer application will also need authenticated player
identities and server-side authorization before presenting any such view.

## Randomness, time and compatibility

The envelope saves the full state of `RandomStream`, including its private key and
counter. Production uses a new secure random key per session; `seeded()` is for
reproducible tests. The stream uses HMAC-SHA256 counter blocks, rejection sampling
for signed 32-bit integer ranges, and Fisher-Yates permutation. It requires 64-bit
PHP. Its versioned algorithm identifier is checked on restore.

Persisting the current deck order alone is insufficient for later shuffles.
Use the supplied stream for every random rule decision, or snapshot an independent
source explicitly. Restoring a model must not draw random values. The trainer
reuses its physical pack and resumes identically through a later reshuffle.
CardDeck allocates fresh `physicalId` values independently when cards are added;
those allocated identities must be saved. Identical future gameplay choices do
not imply identical new physical IDs in two independently branched sessions.
An event-replay implementation would also need to record allocations and external
outcomes. The host currently supplies checkpoints, not a public event/replay log.

`Clock::now()` returns Unix seconds. Inject a test clock through `GameRegistry`.
Store deadlines and let the model decide what detachment or a domain pause means.
Restoring must not implicitly resolve an expired deadline; expose a legal model
action or use a separately designed scheduler. The terminal has no automatic
scheduler or reaction-speed transport. Its capabilities are `sequential-input`,
`actor-selection` and `interactive-input`. Declare additional requirements so an
incompatible adapter rejects the model instead of silently changing its rules.

The initial session format is 1. Identity checks include the model ID, ruleset
ID, rules identity, model state schema and catalog identity. Each model validates
every zone, role, pending decision and score in its own state. Store CardDeck's
physical IDs as part of its snapshot; restoring a saved session must not allocate
new identities for existing cards.

See the [model contract](GAME-MODEL-CONTRACT.md) and
[worldwide family survey](CARD-GAME-SURVEY.md) for the reasoning and capability
boundaries. No coverage result claims that every surveyed game has been built.
