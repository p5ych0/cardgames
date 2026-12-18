# Game model contract

Status: executable model protocol, implemented and checked on 2026-12-18.
The architecture requirements below are backed by typed contracts and contrasting
conformance fixtures. Remaining adapter and application capabilities are explicit
in the implementation audit; they are not implied by arbitrary snapshot fields.

## Ownership boundary

CardGames is a host for supplied game models. Its shared code handles command
transport, rendering a supplied view, model selection and persistence. A model
owns every decision about what constitutes a legal game.

```mermaid
flowchart LR
    UI[Terminal or another adapter] <--> Host[Session host]
    Host <--> Model[Supplied game model]
    Host <--> Store[Private checkpoint store]
    Model --> Rules[Ruleset and card catalog]
    Model --> Cards[CardDeck primitives]
```

This diagram describes responsibilities, not additional implemented classes.

| Host responsibility | Model responsibility |
| --- | --- |
| Discover explicitly registered models and display their descriptions | Declare identity, ruleset version, player constraints and supported setup options |
| Collect input and identify its actor/viewer | Validate participant membership, eligibility and the requested action |
| Deliver a command to the current state | Decide dealing, bidding, turn/phase transitions, effects and legal moves |
| Render only the model's public projection | Decide which cards, roles and facts the viewer may know |
| Atomically persist one coherent session | Describe all private state and validate its domain invariants on restore |
| Deliver injected clock and checkpointed randomness services | Decide when time or randomness matters and what its outcomes mean |
| Display results and continuation choices | Calculate scores, decide completion, permitted continuation and winners/losers |

The host must not assume conventional suits, a fixed rank order, one deck, equal
hands, a clockwise next player, one active player, a maximum-score winner or a
single numeric finish condition. `q` and end-of-input detach this terminal; they
do not constitute a game-rule action or permission to pause a competitive clock.

The bundled trainer lives in [examples/Trainer/TrainerGame.php](../examples/Trainer/TrainerGame.php).
`TrainerGame::act()` is its rules implementation. Registration lives in
[config/games.php](../config/games.php), outside the shared console and session
classes. Models from separately installed Composer packages can be registered in
the same way. Registration is trusted application configuration; checkpoint data
must never select arbitrary PHP classes or files to execute.

## What a model must describe

### Identity, participants and setup

Declare a stable model ID, a ruleset/variant ID and version, a state schema
version and any card-catalog version. These are different identities: changing a
scoring rule need not change the JSON shape; validate the saved identity against
the registered model before continuing a session.

Declare `min_players` and `max_players`, together with exact allowed counts or a
setup validator where an interval is insufficient. Define teams, seating,
dealer/leader selection, asymmetric roles and whether participants can join,
leave, be eliminated or be replaced. A human, bot or remote controller is not the
same thing as a seat. Player IDs must survive restoring the session.

Specify configuration dependencies: a selected variant can change the permitted
players, number of packs, available cards, starting resources and deal. Reject an
impossible setup before shuffling or creating a saved session. Provide defaults
through the model; the host must not choose game-specific defaults itself.

### Cards, zones and dealing

Describe the actual card catalog and multiplicities rather than assuming a
standard deck enum. CardDeck's `CardSet`, `Deck` and `Deal` are useful primitives,
not mandatory representations of a complete game's board.

Use lower-level `Deck` operations when `Deal::dealRound()` does not fit a game's
distribution or hand management. The equal-round deal helper is not a universal
dealing protocol, and the host must not require models to use it.

Specify ordered/unordered zones, owner versus controller, face state and who can
observe each zone. Keep card-type data, per-physical-copy data and transient
rules-object data distinct. A physical card's stable ID does not imply that all
effects and counters survive a move between zones.

Dealing rules must cover packet sizes and order, first recipient, direction,
unequal hands, face-up cards, a kitty/talon, public cards, burns, cuts, replacement
draws, partial replenishment and redeal conditions. Some steps depend on bids or
previous results. A declarative sequence can serve simple games, but a model must
also be able to execute conditional setup. It selects or accepts an appropriate
shuffler for each deal or later reshuffle.

Define addition, removal, discard recycling and transfers during play, including
who authorizes each movement and any per-copy metadata that moves with the card.
Validate cross-deck physical uniqueness when the rules require it. Saving each
deck to a separate file does not make a multi-deck transfer atomic.

### Actions, actors and visibility

A command needs a named actor, an action ID, typed arguments and a reference to
the state/decision on which it was based. The model validates eligibility against
the current state. The host must not authorize actions solely because a label
was displayed earlier. Concurrency locking prevents lost writes; it does not
prevent a stale command from accidentally becoming a different legal move.

Describe action inputs such as a visible card reference, several selected cards,
a target, a bid, an amount or a constrained choice. Generate available choices
for the current viewer without exposing hidden cards or enumerating every card
combination. A terminal renderer can collect these inputs without knowing the
meaning of a bid or capture.

Support a set of eligible actors, not just `current_player`. The model can wait
for several private commitments, choose when to reveal them, resolve interrupt
priority and require follow-up choices. One person's physical input should not
implicitly impersonate all players in a future network adapter.

A player view must be requested for an explicit viewer and derived from an
allowlist. Seeing one's own hand is not a universal rule. Use permitted action
references when a player must select a card; do not expose a private checkpoint
or hidden identity/order information for convenience. Public transcripts, bot
observations and spectator views need their own projection policies.

### Phases, stopping and continuation

Keep the following boundaries separate:

| Boundary | Meaning and owner |
| --- | --- |
| Terminal detach/reconnect | A transport event; the last committed session persists |
| Domain pause/resume | A model-authorized state transition with explicit clock and pending-action semantics |
| End of a trick, bout, hand or round | A model phase transition; it may score and start a new deal |
| Bank a result or continue at risk | A game action defined by that model, not a generic pause |
| Finish the match | A model result, possibly after multiple rounds |
| Resign, abort, timeout, elimination or blocked play | Distinct model outcomes or transitions; not interchangeable exceptions |

The model decides whether a finished round permits another deal, who deals next,
which state carries over and whether the match has ended. A generic `complete`
flag alone is insufficient to communicate this lifecycle. A paused model may
still offer resume/abort actions; finishing one player's hand need not finish
the other players' game.

### Scoring and result

Return structured score components for the appropriate subjects (players,
partnerships, teams or the whole group), the scoring boundary, adjustments and
the final outcome. Support negative values, exact fractions or scaled integers,
multiple award pools, ordering/tie-break criteria and shared results. Avoid
floating-point rounding for rules that require exact values.

A model may publish provisional turn scores, settled-round breakdowns and running
match totals together, using separate scopes and components. The host does not
combine them or decide when to settle them. Pending calculations and committed
history belong in model state. A model must preserve these boundaries through
restore so an intermediate result is not credited twice. The custom-scoring
conformance model exercises a separate final adjustment and a lowest-score winner.

The model decides winners, losers, draws and permitted continuation. The host
does not sort a numeric score and declare a winner. Tournament standings across
many independent sessions are a separate optional layer, not a requirement to
embed a tournament engine in every model.

### Persistence, randomness and time

Persist participants, configuration, all zones, phase, scores, commitments,
pending decisions/effects, deadlines and the model's identity/version as one
coherent state. The initial checkpoint format is 1. Validate its shape and model
identity before restoring any state.

Preserving the current shuffled order supports exact continuation only until
new randomness is needed. For reproducible simulation or replay, the model needs
a documented random-stream checkpoint or recorded outcomes, including later
shuffles. Production randomness, its private state and public replay information
must be distinguished; exposing future random outcomes would reveal hidden play.

Time-dependent models need an injected clock and explicit deadlines. State must
say whether time continues during a domain pause or terminal detachment. The
current CLI has no scheduler or concurrent client transport. It cannot silently
claim to support reaction-speed games just because their snapshots serialize.

## Current implementation audit

| Requirement | Current evidence | Status |
| --- | --- | --- |
| Supplied model objects; rules outside the host | `GameRegistry::__construct()`, [GameModule](../src/Game/GameModule.php), [config/games.php](../config/games.php) | Implemented; the shared console has no trainer-specific ID or options |
| Discoverable identity and setup | [GameDefinition](../src/Game/GameDefinition.php), [ModelIdentity](../src/Game/ModelIdentity.php), `ConsoleApplication::execute()` (`info`) | Implemented; model, ruleset, rules version, state schema and catalog are distinct |
| Player limits, exact counts, teams and configuration dependencies | [PlayerLimits](../src/Game/PlayerLimits.php), [GameSetup](../src/Game/GameSetup.php), `GameRegistry::validatedSetup()` | Implemented; model validation precedes random-stream creation; the registered roster is fixed for a session |
| Custom cards, repeated packs, unequal hands, additions and transfers | [DraftTable::start()/supply()/validate()](../tests/Fixtures/DraftTable.php), [DraftConformanceTest](../tests/Games/DraftConformanceTest.php) | Exercised through CardDeck; models own composition, zones and cross-deck physical uniqueness |
| Actor, viewer and eligible actions | [GameCommand](../src/Game/GameCommand.php), [Viewer](../src/Game/Viewer.php), `Session::view()/act()` | Implemented; membership and revision are host checks, eligibility and information policy remain model rules |
| Typed interactive decisions | [InputSchema](../src/Input/InputSchema.php), [Field](../src/Input/Field.php), [ActionPrompt::collect()](../src/Console/ActionPrompt.php) | Implemented: text, integer, boolean, choice, unique multiple choice, bounds and defaults |
| Interrupts, several eligible actors and private commitments | [CouncilConformanceTest](../tests/Games/CouncilConformanceTest.php), [DraftConformanceTest](../tests/Games/DraftConformanceTest.php) | Implemented through model-defined actions and projections; terminal inputs are serialized |
| Pause, round continuation and match completion | [GameStatus](../src/Game/GameStatus.php), [TrainerGame::status()/actions()](../examples/Trainer/TrainerGame.php), [TrainerGameTest](../tests/Games/TrainerGameTest.php) | Implemented; detach, pause, hand boundary, final result and abort remain distinct |
| Structured scores and results | [Score](../src/Game/Score.php), [ScoreValue](../src/Game/ScoreValue.php), [GameResult](../src/Game/GameResult.php) | Implemented: negative/exact fractions, arbitrary subjects, shared results, tied ranks and award pools; no host scoring arithmetic |
| Custom intermediate, cumulative and final scoring | [ScoringRules](../tests/Fixtures/ScoringRules.php), [ScoringConformanceTest](../tests/Games/ScoringConformanceTest.php) | Model-owned formulas, timing, round history, final-only adjustments, lowest-score victory and tie breaks; no double counting on restore or repeated settlement |
| Private storage, concurrent writers and stale commands | [JsonSessionStore::update()](../src/Storage/JsonSessionStore.php), [Session::act()](../src/Game/Session.php), [ConcurrentStoreTest](../tests/Storage/ConcurrentStoreTest.php) | Implemented for one local session; same-revision concurrent commands have one winner |
| Failed in-memory actions and projection isolation | [SessionContractTest](../tests/Game/SessionContractTest.php) | Candidate state and random stream are discarded on failure; views operate on detached copies |
| Compatibility and complete checkpoints | `Session::snapshot()`, [GameRegistry::restore()](../src/Game/GameRegistry.php) | Initial format 1 records identity, roster, options, revision, randomness and model state; malformed state or mismatched identity is rejected |
| Future random choices and later shuffles | [RandomStream](../src/Runtime/RandomStream.php), [StreamShuffle](../src/Runtime/StreamShuffle.php), `TrainerGameTest::testRoundAndResumePreserveTheExactRemainingDealAndLaterShuffle()` | Implemented private versioned stream; future gameplay is reproducible when all external outcomes and identities are also recorded |
| Injected time and model deadlines | [Clock](../src/Runtime/Clock.php), [GameServices](../src/Runtime/GameServices.php), `CouncilConformanceTest::testDeadlineSurvivesRestoreWithoutHostSchedulingOrAutomaticPause()` | Clock and persisted deadlines demonstrated; no automatic scheduler |
| Real-time/network input, authentication, automatic bots and public replay | `InteractiveRunner::CAPABILITIES`, [GameDefinition::requireCapabilities()](../src/Game/GameDefinition.php) | Unsupported by this adapter; required capabilities are checked before creating or playing a session |

## Transaction and continuation semantics

The registry normalizes setup, validates roster and model dependencies, then
creates a random stream. New model state must pass the same restore validation as
a saved state. `Session::act()` checks the expected revision, actor membership and
current action schema, restores a detached candidate, applies the action, validates
its resulting snapshot and commits state plus randomness with one revision
increment. Failed mutations leave the committed session unchanged. The JSON store
adds a file lock, reload and atomic replacement around this operation.

A command retry carrying its original revision is rejected. A command deliberately
resubmitted at a newer revision is a new intent; the host does not keep a request-ID
receipt log. Private simultaneous commitments are supported as separate serialized
commands. A stale participant must refresh their view and choose again; the adapter
does not automatically replay their old decision.

The host's rollback covers snapshot state and its random stream, not external
files, network calls, global/static mutation or services with side effects. Models
must keep projections and restore free of side effects. Restore is explicitly
checked for random-stream consumption. All private zones, decisions, effects and
model-owned random state belong in the one model snapshot.

The supplied stream preserves later rule randomness. Existing CardDeck physical
IDs survive snapshots and transfers. Fresh IDs allocated by `Deck::add()` use
CardDeck's independent entropy; save them after allocation. Two independently
branched sessions that add a new card are not promised identical newly allocated
IDs. Reusing a saved physical pack, as the trainer does, permits exact checkpoint
comparison through subsequent shuffles. Public replay/event recording is a
separate capability and must never expose the private random key or hidden stock.

The participant roster is immutable for a session. Models may track active or
eliminated seats, roles and controller policies within it; admitting entirely new
participant IDs requires a future explicit host operation. Controller labels do
not launch bots. `--as` is trusted local actor selection, not authentication.

## Acceptance evidence and next boundary

1. **The minimum typed protocol is implemented.** Descriptor, roster/setup,
   actor/viewer, action schema, lifecycle, scoring, result, clock/randomness and
   versioned compatibility have executable types and validation tests. Conditional
   dealing, priority and scoring stay in the model; there is no universal rule
   interpreter or imposed clockwise next-player algorithm.
2. **Contrasting conformance fixtures pass through the same host.** The trainer
   demonstrates several practice hands and pause/resume. Council demonstrates
   asymmetric team roles, interruption and a persisted response deadline. Garden
   draft permits two or four players but rejects three, combines custom packs,
   deals unequal hands, collects hidden selections and returns a shared result.
3. **Whole-session recovery is tested.** Tests cover invalid setup before random
   allocation, views with hidden own cards, private commitments, round/match
   boundaries, custom per-round shuffle strategies, additions/transfers and
   ownership checks, staged custom scoring and exact components, later reshuffles, stale/repeated
   commands, rollback, checkpoint limits and concurrent local file updates.
4. **Seven bundled profiles have executable rules and scoring.** See the
   [game guide](BUNDLED-GAMES.md) for Durak, Preferans, Holdem, Ochko and Blackjack
   variants and their explicit limitations. [Chip and dice composition](COMPOSING-RESOURCES.md)
   also passes through the same transactional host.
5. **Additional adapters remain separate work.** Reaction-speed
   transport, authenticated remote players, automatic bots/timers, public replay,
   tournament aggregation and additional game families need their own explicit
   interfaces and tests. Neither the fixtures nor a coverage figure imply that all
   surveyed games or their regional variants are implemented.

See the [module guide](ADDING-A-GAME.md) for API usage and the
[card-game family survey](CARD-GAME-SURVEY.md) for the published-rule evidence.
