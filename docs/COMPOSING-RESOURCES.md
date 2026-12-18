# Cards, stakes, dice and external packages

CardGames remains a host for models. CardDeck is the separately packaged card
ownership/shuffling component. The optional `ChipLedger` and `Dice` components
add small reusable mechanisms without adding a betting algorithm or a board-game
turn order to the host. No additional package is needed for these implementations.

```mermaid
flowchart TD
    Host[Session: validate, copy, act, restore, commit] --> Model[Custom GameModule / Game]
    Model --> Cards[CardDeck: custom cards, packs, physical ownership]
    Model --> Chips[ChipLedger: conserved integer balances]
    Model --> Dice[Dice: numeric or custom faces]
    Model --> Rules[Model rules: legal wagers, effects, scoring]
    Random[GameServices.random: saved stream] --> Cards
    Random --> Dice
    Model --> Snapshot[Private snapshot: all component states and pending decisions]
```

## Cards

Use CardDeck's `Card`, `CardSet`, `Deck` and `ShuffleStrategy` APIs. A board game
can have entirely custom faces, repeated packs and several independently owned
decks. The model owns zones, supply additions and transfers; CardDeck preserves
physical identity across transfers. `StreamShuffle` connects shuffling to the
session stream. A model can choose a different strategy for each deal; any such
strategy must use the supplied stream or save every external outcome needed for
continuation.

`OrderedShuffle` accepts a complete top-first list of deck-local IDs for scripted
tests, including physically distinct copies with identical faces. `CardTable`
accepts either a `RandomStream` or any CardDeck `ShuffleStrategy` when creating
or resetting a table. Preferans exposes a per-hand factory; see
[deterministic scenarios](DETERMINISTIC-SCENARIOS.md) for its checkpoint contract.

Bundled standard-card games use their `games/Common/CardTable` helper. A custom
game does not have to use that helper or its standard-card `Cards` utilities.
It can work directly with CardDeck or a different component behind its own API.

## Chips and wagers

[`ChipLedger`](../src/Components/ChipLedger.php) accepts named accounts with
nonnegative integer balances. `transfer()` rejects unknown accounts, self
transfers, negative amounts and overdrafts. Transfers conserve total supply;
the component does not mint chips, infer winners or authorize a bet. Its
supported total supply is bounded at one billion units.

The model chooses the unit and persists `snapshot()` with its other state.
Holdem uses whole chips, per-street contributions and game-specific minimum-raise
and side-pot rules in `games/Holdem/Betting.php` and `games/Holdem/Pots.php`.
Ochko/Blackjack use half-chip units and reserve both the player's stake and bank
cover in escrow. Their model determines payouts and returns unused cover. These
are different betting policies over the same accounting mechanism.

For another game, accounts can represent energy, coins or an auction deposit.
Define resource creation/destruction explicitly in that model if needed;
`ChipLedger` deliberately represents a conserved supply. Bankroll data and
pending wagers must travel in the same session checkpoint as cards and rules.
These components have no payment processor or real-money wallet integration.

## Dice

Create `new Dice($services->random)` inside a model. `roll(6, 2)` returns two
ordinary d6 results. `faces(['hit', 'hit', 'miss', 'shield'], 3)` rolls three
custom symbol dice; repeated faces give integer weights. Coins and polyhedral
dice work through the same methods. Numerical dice support 2-2147483647 sides,
custom dice 2-10000 faces, and each call supports 1-1000 rolls.

Dice does not keep a separate random seed. Cards and dice can consume one stream
in a model-defined order. Store actual outcomes that remain relevant in the
model snapshot; the stream checkpoint reproduces future draws. Rendering and
restoring a view must not roll dice. Do not expose the private stream checkpoint
as evidence of public fairness or as a client-visible replay.

The fixture [`ResourceGame::act()`](../tests/Fixtures/ResourceGame.php) spends
energy, rolls dice, shuffles and draws a custom spell in one action.
[`ResourceCompositionTest`](../tests/Components/ResourceCompositionTest.php)
rejects an effect after all three resources changed, verifies the stored state
is unchanged, then checks exact future rolls/cards/balances after reload.

## Independently packaged models and adapters

An installed Composer package can expose its own `GameModule`. Register the
object in `config/games.php`; no change to the console or store is necessary.
Use constructor injection inside the module for scoring policies, catalogs,
betting rules, dice-face catalogs or adapters to other libraries. Give materially
different profiles distinct model/ruleset identities, or expose a validated
setup option if the same model supports both. Save those options with the session.

For a third-party dice, betting or board library, write a model-side adapter that:

1. Accepts the session's random stream or records its external outcomes.
2. Snapshots all mutable component state as plain arrays and validates it on restore.
3. Performs effects on the session candidate; does not mutate a shared singleton,
   external wallet or database before the session commits.
4. Supplies only the appropriate public/player projection through `GameView`.

The current components can later be extracted behind stable APIs when another
consumer needs them. There are no placeholder dependencies or assumed external
packages. Remote payments, multi-process shared wallets and public verifiable
randomness would need additional transaction protocols; the local session lock
does not provide those capabilities.
