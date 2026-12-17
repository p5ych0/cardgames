# Game model contract and implementation gaps

Status: architecture specification and gap assessment, checked on 2026-12-17.
The current executable extension points are `GameModule` and `Game`; several
requirements below still need explicit typed contracts and conformance tests.
They are not implemented merely because an arbitrary array could contain them.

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
| Deliver configured time/randomness services when supported | Decide when time or randomness matters and what its outcomes mean |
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
scoring rule need not change the JSON shape, but can still invalidate old games.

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

The model decides winners, losers, draws and permitted continuation. The host
does not sort a numeric score and declare a winner. Tournament standings across
many independent sessions are a separate optional layer, not a requirement to
embed a tournament engine in every model.

### Persistence, randomness and time

Persist participants, configuration, all zones, phase, scores, commitments,
pending decisions/effects, deadlines and the model's identity/version as one
coherent state. Reject incompatible versions explicitly. A new project does not
need migration history, but it still needs an explicit compatibility policy.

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
| Host accepts supplied model objects | [GameRegistry::__construct()](../src/Game/GameRegistry.php), [GameModule::start()/restore()](../src/Game/GameModule.php), [config/games.php](../config/games.php) | Implemented; no game ID or trainer option is hard-coded in the shared console |
| Concrete game rules outside the host | [TrainerGame::act()](../examples/Trainer/TrainerGame.php) | Implemented for the demonstration only |
| Model-specific setup and actions | [Game::act()](../src/Game/Game.php) and [GameModule::start()](../src/Game/GameModule.php) accept argument arrays | Executable hook exists; no typed discovery/schema contract |
| Minimum/maximum and exact allowed player counts | Trainer validates its selected seat and uses its own fixed three-seat setup | No shared model descriptor, roster or setup validation contract yet |
| Custom cards, combined packs, additions and transfers | CardDeck public primitives are available to a supplied model | Library capability; no complete game-model conformance fixture exercises all of it here |
| Explicit actor and viewer context | [Game::view()/act()](../src/Game/Game.php) have no viewer/actor parameters | Missing; a trainer's selected seat is not a multiplayer identity model |
| Parameterized interactive decisions | [ConsoleApplication::execute()](../src/Console/ConsoleApplication.php) accepts named options; [InteractiveRunner::play()](../src/Console/InteractiveRunner.php) selects a zero-argument action | Missing generic interactive input schema and prompts |
| Pause, continuation and several completion boundaries | [GameView::$complete](../src/Game/GameView.php); terminal quit retains the checkpoint | Only transport persistence exists; no shared lifecycle contract |
| Structured scoring and final result | [GameView::$lines](../src/Game/GameView.php) can display arbitrary text | Missing typed score/result contract and validation |
| Private persistence and concurrent file writers | [JsonSessionStore::update()](../src/Storage/JsonSessionStore.php) locks, reloads and replaces one checkpoint | Implemented for one local session; not cross-session transactions or stale-command detection |
| Ruleset compatibility | [Session::snapshot()](../src/Game/Session.php) records envelope version, game ID and private state | Missing explicit ruleset/catalog identity and a compatibility check |
| Future randomness, timers and replay | The trainer restores its already-shuffled deal | No generic random-state, clock, event/replay or deadline contract |
| Concurrent or real-time input | Sequential terminal loop | Unsupported by this adapter |

The counter fixture proves that routing and persistence accept an unrelated
model. It does not prove complete support for multiplayer card games. The survey
identifies design requirements; neither this table nor a high coverage figure
turns them into implemented features.

## Implementation order and acceptance criteria

1. **Specify and implement the minimum model protocol.** Add a discoverable
   descriptor, player/setup constraints, explicit actor/viewer context, structured
   action inputs, lifecycle and result types, and versioned restore validation.
   Keep conditional rule decisions in the model. Do not build a universal rule
   interpreter or a mandatory `next_player = (seat + 1) % players` engine.
2. **Prove the protocol with contrasting models.** In addition to the trainer,
   use focused conformance fixtures for an asymmetric/team game and a cooperative
   or simultaneous-choice game with custom cards. Verify two/ four players can
   be allowed while three is rejected; also verify invalid setup creates no save.
3. **Test transitions and whole-session recovery.** Cover chosen deal order,
   unequal hands, card addition/transfer identity, hidden-view projections,
   interrupts/commitments, round versus match completion, pause/resume policy,
   exact score components and restoring at every decision boundary. Resume through
   a later reshuffle, not only immediately after the initial deal. Reject stale
   or repeated commands according to the model/host protocol.
4. **Add adapters and shared helpers only when required.** Family-specific
   trick evaluation, meld logic or bidding helpers can be reused by models.
   Concurrent clients, clocks and tournament aggregation need their own explicit
   capability boundaries. They do not belong in the basic terminal input loop.

The evidence behind these requirements is in
[Card game families and host requirements](CARD-GAME-SURVEY.md).
