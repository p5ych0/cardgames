# Adding a terminal game

## Module boundary

Use the existing trainer as a working reference:
[TrainerModule::start()](../examples/Trainer/TrainerModule.php),
[TrainerGame::act()](../examples/Trainer/TrainerGame.php) and
[TrainerGame::restore()](../examples/Trainer/TrainerGame.php).

1. Implement a model in its own Composer package, or add a local example under
   `examples/` with its own PSR-4 autoload mapping. Implement
   [GameModule](../src/Game/GameModule.php) with a unique lowercase ID and a title.
   Validate every start option before constructing a game.
2. Implement [Game](../src/Game/Game.php). Its `view()` builds a
   [GameView](../src/Game/GameView.php) containing a title, public summary lines,
   action IDs and labels, and a completion flag. `act()` validates the current
   phase, actor and arguments before changing state. `snapshot()` returns all
   private state required to continue the game.
3. Validate a versioned state shape in `GameModule::restore()`, then reconstruct
   the game. Check game-specific invariants in addition to CardDeck's validation.
   Do not accept a class name from JSON or deserialize arbitrary PHP objects.
4. Register the module explicitly with `GameRegistry` in
   [config/games.php](../config/games.php). This makes it available to `list`,
   `new`, `show`, `act` and `play` without changing the console router or store.
5. Add tests for legal and illegal transitions, information visible to the player,
   restore at each phase, and continuing an original and restored game identically.
   Run the Docker checks and coverage commands documented in the README.

Game modules own players, phases, turn order, legal moves, victory conditions,
scoring and any bots. There is no imposed universal turn model. All application
state belongs in the module snapshot; avoid external side effects inside an
action, because the session store cannot roll those back.

The menu calls an action without arguments. Use the generic `act NAME ACTION
--key=value` command for parameterized actions until a game supplies richer input
handling. Action IDs should be simple nonnumeric words; `q` and `quit` are reserved
for leaving the interactive menu.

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
  implementation. Deterministic randomizers are useful in tests; saved sessions
  persist the actual shuffled order instead of depending on a seed.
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

The store does not replace the previous checkpoint if validation, an action or
serialization fails. However, a `Game` used directly in memory should also reject
illegal actions before partial mutation. Library operations are atomic within
their documented scope; several separate calls do not become an in-memory
transaction automatically.

Always build the player view from an explicit allowlist. Full deck snapshots,
physical IDs, hidden hands, the talon and future stock order belong only in private
state. A future multiplayer application will also need authenticated player
identities and server-side authorization before presenting any such view.

## Contract status

The interfaces above are executable extension hooks, not a complete generic game
protocol. They do not yet declare player limits, actor/viewer identities,
structured action inputs, lifecycle or score/result types. Follow the
[game model contract and gap assessment](GAME-MODEL-CONTRACT.md) when designing
these additions. The [worldwide family survey](CARD-GAME-SURVEY.md) records the
rule differences behind the requirements. Terminal quit only detaches the UI;
domain pause, continuation and match completion remain model decisions.
