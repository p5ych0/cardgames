# Dealers, shuffle choices and cuts

A dealer is a role assigned by a game model. It need not be the participant who
acts first, the poker button or the banker. `Components\Dealer` records the role,
each dealer's shuffle preference and the completed dealing steps. Models decide
when to assign or replace it and whether a human must cut the pack.

## Bundled policies

| Profile | Dealer and replacement | Cutting policy |
| --- | --- | --- |
| Throw-in / transfer Durak | Last configured seat first; previous loser thereafter. After a draw, rotate clockwise. `dealer-order=clockwise` rotates after every hand. | No cut by default. The explicit house rule `cut=true` asks the previous seat to move 1 through pack size minus one cards. |
| Sochi / Leningrad Preferans | Last configured seat first, then every real seat clockwise, including both seats at a two-player table. The four-player dealer may return the last whist and take over one defender hand. | Required; previous real seat cuts 4-28 cards. The dummy never cuts or deals. |
| Holdem, `dealer=players` (default) | Button seat deals; the button moves to the next funded seat. | `cut=true` by default; previous funded seat cuts 4-48 cards. |
| Holdem, `dealer=house` | Automatic dealer stays assigned while the button moves independently. | Same optional cut, offered to the funded seat before the button. |
| Ochko | Human banker deals. `rotate-bank=true` moves to the next sufficiently funded seat; `false` retains the banker. | `cut=true` by default; previous seat cuts 1-35 cards. |
| Blackjack | Automatic house dealer. | `cut=true` by default; the offer rotates across configured participants at each new shoe, not on reused rounds. Range: 1 through shoe size minus one. |

Durak's ordinary no-cut procedure and loser-deals rule follow
[Pagat's dealing description](https://www.pagat.com/beating/podkidnoy_durak.html#deal).
The optional ordinary cut is a declared house rule: the traditional joke of
making someone who touches the pack become the fool is not implemented.
Poker distinguishes player dealing from a non-playing dealer and moving button;
see [Pagat's preparation and dealing rules](https://www.pagat.com/poker/rules/).
The specific cut bounds and bank rotation above are explicit profiles, not a
claim that every club or casino uses the same procedure.

`cut=false` is available for Durak, Holdem, Ochko and Blackjack. Preferans always
requires its cut. Blackjack keeps the remaining shoe across rounds by default. The cut-card
position is `penetration` percent of the pack count; reaching it completes the
current round before a new shuffle and cut. A conservative capacity reserve may
require an earlier shuffle. `continuous-shoe=false` selects per-round shuffling.

## Player-dealt hands

Before a player's first deal, only `shuffle --type=ID` is offered to that dealer.
No random numbers are consumed and no cards are distributed before the choice.
On their subsequent deal they may choose a new type or use `keep-shuffle` to
confirm their saved preference. Preferences belong to participant IDs, not to
seat labels displayed by the terminal, and survive process restarts.

Built-in IDs are `uniform`, `riffle`, `overhand` and `hindu`. Riffle and overhand use
seven passes. Hindu uses 35 passes with packets of 1-12 cards. Their random source is the
session's saved stream through `StreamEngine`; the descriptions do not imply
that these algorithms have identical statistical properties.
The [PHP comparison with and without a cut](reports/PERFORMANCE.md) found
more surviving adjacent pairs for Hindu than for uniform at every pack size.

Table-specific catalogs take an immutable, nonempty allow-list. Competitive tables
and tables reserving profile funds allow only `uniform`, use server-created secure
streams and enforce their required dealing options again during restoration.
Physical shuffles belong to friendly play without profile reservations. Trusted
test catalogs remain separate. See [worker ownership](OCTANE.md).

After selection, the assigned cutter acts if required. The dealer then confirms
`deal`. Without a required cut, selection proceeds directly to `deal`. Changing
the shuffle after the cut phase starts is rejected.

For a fresh three-player Preferans session:

```bash
bash scripts/play.sh new table --game=preferans-sochi --players=3
bash scripts/play.sh act table shuffle --as=p3 --revision=0 --type=riffle
bash scripts/play.sh act table cut --as=p2 --revision=1 --count=8
bash scripts/play.sh act table deal --as=p3 --revision=2
```

Always use the revision from the current view for later actions. The next hand
starts with another choice or confirmation; it does not silently shuffle using
someone else's preference.

## Automatic dealers

The automatic dealer uses the model's `shuffle` setup option, defaulting to
`uniform`. It shuffles once when the round is prepared. With a required cut,
play waits for the assigned participant; after that cut the automatic dealer
completes the dealing step. Without a cut, preparation continues automatically.

```bash
bash scripts/play.sh new casino --game=blackjack --players=2 --shuffle=hindu
bash scripts/play.sh act casino cut --as=p1 --revision=0 --count=52
bash scripts/play.sh new poker --game=holdem --dealer=house --cut=false --shuffle=riffle
```

The reserved internal ID `Dealer::HOUSE` is not a login or a participant that the
terminal can impersonate. The game controls automatic operations. Poker's
button, betting order and funded-seat filtering remain model responsibilities.

## Custom shufflers and custom games

Every bundled module accepts a `ShuffleCatalog`. Register trusted factories with
stable IDs; factories receive the one-based hand number and the candidate's
`RandomStream`. They can select different algorithms or fixed orders each hand.

```php
use P5ych0\CardDeck\Shufflers\ShuffleStrategy;
use P5ych0\CardGames\Games\Holdem\HoldemModule;
use P5ych0\CardGames\Runtime\OrderedShuffle;
use P5ych0\CardGames\Runtime\RandomStream;
use P5ych0\CardGames\Runtime\ShuffleCatalog;

$catalog = new ShuffleCatalog([
    'training' => [
        'label' => 'Alternating scripted packs',
        'factory' => static fn (int $hand, RandomStream $random): ShuffleStrategy
            => new OrderedShuffle($hand % 2 === 1 ? range(0, 51) : range(51, 0)),
    ],
]);
$module = new HoldemModule(shufflers: $catalog);
```

For a player dealer, select `training`. For an automatic Holdem dealer, normalize
setup with `dealer=house` and `shuffle=training`. See
[deterministic scenarios](DETERMINISTIC-SCENARIOS.md) for physical IDs, prescribed
post-cut hands and exact move scripts.

Custom models can compose `Components\Dealer` directly without inheriting a
bundled game. Call `begin()` with the assigned dealer, optional cutter and cut
bounds; use `shuffle()`, `cut()` and `complete()` for its steps. Save `snapshot()`
in the model checkpoint and use `restore()` with the same participant roster and
catalog. A replacement may be assigned only after the prior deal is complete.
The model must check its own replacement rules, round count, cut policy and card
ownership on restore; a structurally valid dealer history does not establish
that a game allowed those assignments. `games/Common/DealFlow` supplies that
integration for the bundled card models.

Do not serialize executable factories or accept them from player input. Keep the
same trusted catalog configuration when reopening a session. Unknown saved IDs
are rejected. Factory failures, invalid roles, stale commands and invalid cuts
leave the saved session and random stream unchanged. Views and restore never
invoke a shuffle factory. Checkpoints remain private because they contain the
pack order and random-stream state.
