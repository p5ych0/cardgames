# Bundled game profiles

These are executable, local human-playable models, registered in
[`config/games.php`](../config/games.php). A profile's options are fixed when a
session starts and are saved with it. `info ID` lists current defaults and bounds;
the model remains responsible for every rule and score. Rules and state formats
start at version 1. Sources were checked on 2026-12-18.

| ID | Players | Cards | Result |
| --- | --- | --- | --- |
| `durak` | 2-6 individuals | 36 or 52 | Losses per hand; fewest losses in a match |
| `durak-transfer` | 2-6 individuals | 36 or 52 | Same, with transfers before any cover |
| `preferans-sochi` | 2-4 | 32 | Pool, mountain, directed whists, exact settlement |
| `preferans-leningrad` | 2-4 | 32 | Leningrad prices and pool accounting |
| `holdem` | 2-9 | 52 | Conserved virtual chips, pots and final stacks |
| `ochko` | 2-6, including a human banker | 36 | Settled chip profit against the bank |
| `blackjack` | 1-7 against an automatic house | 1-8 packs of 52 | Settled chip profit, including half chips |

The existing `trainer` is an additional practice model. These profiles do not
claim every regional convention. Partnership Durak, five-player Preferans,
pass-card transfers, poker tournament administration and real-money payments are
outside these profiles. The host accepts separate custom modules for other rules.

## Play a session

```bash
bash scripts/play.sh list
bash scripts/play.sh info durak-transfer
bash scripts/play.sh new duel --game=durak-transfer --players=2 --hands=3 --transfer-first=false
bash scripts/play.sh show duel
bash scripts/play.sh play duel --as=p2
```

Choose the seat shown by `To act`; it is not always `p1`. A player's interactive
session returns when another participant must act. Reopen `play` with that
participant's ID. `q` detaches without changing the game. At a hand boundary use
`next`; all profiles preserve physical cards and reshuffle with the saved stream.

Card inputs use the IDs printed in the prompt, such as `c0`, not face names.
`+` means ten in CardDeck's face codes. Multiple-card inputs are comma separated.
For scripted actions, always supply the revision from the latest view.

See [dealers, saved shuffle choices and cut policies](DEALING.md) for the
pre-deal steps shared by these profiles. They are part of each saved session.

## Throw-in and transfer Durak

The individual profiles follow [Pagat's throw-in rules](https://www.pagat.com/beating/podkidnoy_durak.html)
and [transfer rules](https://www.pagat.com/beating/perevodnoy_durak.html), with the
explicit table choices below. Six cards are dealt per seat. The exposed trump
stays under the stock; when all cards are dealt, the last dealt card establishes
trump. The lowest held trump starts the first hand.

An opening attack contains one rank. Later throws match ranks already on the
table. Defence uses a higher same-suit card or a trump. Taking leaves a throw-in
window open. Attacks cannot exceed the configured cap or the defender's starting
hand. Attackers receive serialized opportunities to throw or pass.

Transfers add matching cards before any cover and move defence clockwise. Each
transfer checks the new defender's capacity, including when it circles back.
Refill starts with the original attacker and ends with the final defender.
Successful defence grants the next attack; taking skips that defender. Empty
seats leave after stock exhaustion. A simultaneous empty finish is a draw.

| Option | Default | Modification |
| --- | --- | --- |
| `cut` | `false` | Optional ordinary cut by the previous seat; not the traditional cutting trap |
| `dealer-order` | `loser` | Previous loser deals; clockwise after a draw. `clockwise` rotates every hand |
| `pack` | `36` | `36` or `52` |
| `hands` | `1` | 1-50; match scores accumulate losses |
| `attack-limit` | `6` | 1-6 attacks per bout |
| `first-bout-limit` | `6` | An additional first-bout cap, e.g. `5` |
| `throwers` | `all` | `all` or defender `neighbours` |
| `transfer-first` | `true` | Permit first-bout transfers. Only `durak-transfer` accepts this field |

The initial dealer is the last configured seat. Each dealer chooses their saved
shuffle before dealing clockwise from their left. Subsequent hands start left of the previous loser; after a draw the lowest-trump
rule is used again. Trump exchange and partnerships are not enabled.

## Sochi and Leningrad Preferans

These support two, three or four participants, with three as the default, based on the
[Preferans Codex, sections 3-4](https://game-wiki.guru/published/igryi/preferansa-kodeks.html)
and the general [Gambler rules](https://www.gambler.ru/Preferans_rules).
The last seat deals first; the deal moves clockwise to the next real participant
after every hand, including all-pass and unopposed hands. The dealer first
chooses `shuffle --type=ID` or confirms their saved choice with `keep-shuffle`.
Before any cards are dealt, the dealer's previous seat (right-hand neighbour) must `cut` 4-28 cards
from the top to the bottom. The dealer then performs `deal`: five clockwise
circuits of two-card packets, with a two-card kitty after the first circuit.
No one can see a card or start bidding before these actions complete. Cutting
does not reshuffle the cards. Choice, cut and deal phases can all be saved and resumed.

```bash
bash scripts/play.sh new four --game=preferans-sochi --players=4 --pool=20
bash scripts/play.sh act four shuffle --as=p4 --revision=0 --type=uniform
bash scripts/play.sh act four cut --as=p3 --revision=1 --count=16
bash scripts/play.sh act four deal --as=p4 --revision=2
bash scripts/play.sh play four --as=p1
bash scripts/play.sh new two --game=preferans-leningrad --players=2 --pool=20
bash scripts/play.sh play two --as=p2
```

Auction order
is spades, clubs, diamonds, hearts, no trump at levels 6-10; first-call misere
falls between 8NT and 9S. Earlier seats can hold an equal bid. A pass is final.
The declarer exposes the kitty, privately discards two and declares at least the
winning bid. A misere bid is binding.

Defenders choose whist/pass, half-whist on six/seven, and return of whist.
A lone whister chooses open or closed play; open defence gives that whister
control of both hands. Follow suit, otherwise trump. Misere has no trump and
requires zero tricks. In open misere a declarer on first hand leads before
defenders expose their cards. With three participants, all-pass play uses the
kitty suits for the first two tricks and first hand leads the first three tricks.

### Two participants: a 32-card dummy-hand convention

The [Gambler hussar rules](https://www.gambler.ru/Preferans_hussar) describe the
dummy-hand structure; other local two-player conventions also exist. Here the
dummy is always first hand, followed by the non-dealer and dealer. It receives
ten cards but never bids, acts independently, votes or has a scoring account.
The two humans bid in that order. On a contract the sole defender can whist,
pass, or take half-whist on six/seven without a third participant's confirmation.
Whisting opens both defensive hands; the defender controls both in turn. Misere
also uses open defence, regardless of `misere-open`. The dummy leads first.
Its tricks count towards the sole whister's full defence quota and payout;
there is only one real defender's consolation payment and no gentleman split.

On all-pass hands the dummy and kitty stay hidden and unused. The non-dealer
leads, and ten two-card tricks are played; each winner leads the next trick.
Only the humans enter amnesty and scoring. A mountain-point difference settles
at ten whists per point, including the selected profile's pool adjustment.
Other pricing/progression options retain their explicit Sochi/Leningrad values.
This is not the separate 24-card, two-kitty convention.

### Four participants: a rotating dealer

The dealer receives no hand and cannot bid or defend; the next three seats play.
All four keep pool, mountain and whist accounts, participate in pool help where
applicable, and must agree to early settlement. When a normal contract fails,
the dealer receives consolation per missing trick at the profile's whist price.
Optional `dealer-kitty` rewards useful cards on normal contracts: one ace or a
suited king/queen counts as one trick, a suited ace/king as two, and two aces as
three. It defaults to off and does not pay on misere or all-pass hands. After both defenders pass, or after a half-whist offer is accepted by the other
defender, the sitting dealer gets the final decision. `decline-whist` settles the
offer. `inspect-hand --hand=ID` privately reveals one defender hand, after which
`return-whist` accepts its control and defence liability. A second inspection is
not allowed. The dealer then chooses open or closed defence. The displaced player
cannot play that hand; open defence gives the dealer both hands. A declined
half-whister remains excluded from whist payments. The dealer's consolation is
counted once, and the displaced passer retains their consolation unless excluded.
Physical tricks keep their original hand labels; score ownership follows the
returned whist.

On all-pass hands the dealer's first and second kitty cards automatically lead
the first two tricks and can win them. Those tricks contain four cards; the
remaining eight contain three. The first active seat leads trick three,
regardless of who won trick two. Dealer tricks enter mountain accounting and
amnesty; a dealer with zero tricks receives the usual zero-trick pool credit.

| Accounting | Sochi default | Leningrad default |
| --- | --- | --- |
| Pool for contracts 6/7/8/9/10 | 2/4/6/8/10 | 2/4/6/8/10 |
| Declarer shortfall / trick whist price | Contract price | Twice contract price |
| Whister shortfall liability | Full price | Half doubled price |
| Lone whister when declarer fails | Greedy; passer gets consolation | Gentleman split, except a declined half-whist |
| Pool help | Fill other pools; 10 whists per point | No help; pool may exceed target |
| Unfinished/excess pool at settlement | Mountain adjustment 1:1 | Mountain adjustment 2:1 |

Misere pays ten pool points; each taken trick costs 10/20 mountain points.
Defence quotas are 4/2/1/1/1; with two whisters the second carries the one-trick
obligation on high contracts. Raspasy starts at 1/2 mountain points per trick;
zero tricks credits the current trick price to the pool. Options explicitly
select progression and amnesty. No real-money value is assigned to a whist.

| Option | Default | Supported choice |
| --- | --- | --- |
| `pool` | `20` | 1-500 per player |
| `hands` | `50` | Agreed 1-200 hand limit |
| `raspasy-progression` | `arithmetic` | `flat`, `arithmetic`, `geometric` |
| `raspasy-limit` | `3` | Cap at progression step 1-3 |
| `amnesty` | `true` | Subtract the smallest all-pass trick count |
| `exit-seven` | `false` | Optional seven minimum after all-pass |
| `misere-open` | `true` | Open or closed defenders |
| `dealer-kitty` | `false` | Optional useful-kitty bonus with four participants |
| `gentleman` | Profile-specific | Sharing convention on failed contracts |
| `responsibility` | Profile-specific | `full` or `half` whister liability |

The view exposes current trick counts and the cumulative ledger. Its projected
settlement includes unfinished pools and uses exact fractions of a whist; totals
sum to zero without rounding. A complete aggregate pool or the agreed hand limit
ends the match. Between hands, every real participant can vote `end`; `continue`
declines that proposal. This keeps early settlement explicit.

For reproducible tests, inject a different CardDeck `ShuffleStrategy` for each
hand through `PreferansModule`. See [deterministic scenarios](DETERMINISTIC-SCENARIOS.md)
for fixed card orders, cut semantics, checkpoint handling and executable examples.

## No-Limit Texas Holdem

Card and betting rules use [PokerStars' Holdem description](https://www.pokerstars.com/poker/games/texas-holdem/)
and the [Poker TDA rules, sections 21, 23, 45 and 49](https://www.pokertda.com/view-poker-tda-rules/).
This is a finite local table with a moving button, not a complete TDA tournament.
The button advances to the next funded seat. Heads-up, it posts the small blind,
acts first preflop and last after the flop.

Two hole cards and five community cards form the best five-card hand. There is
one burn before each board street. `raise --total=N` means the total committed
on this street, excluding antes and earlier streets. An incomplete all-in raise
does not reopen action for a player unless cumulative new bets reach a full
raise since that player's last action. A prior check does not prevent raising a
short opening bet. Postflop a short opening all-in can be called as-is; a raise
must add at least the big blind. Preflop the nominal big blind remains the opener.

Each contribution layer is a separate pot. Folded chips stay in, uncalled chips
return, and each tied pot is split independently. Odd chips go clockwise from
left of the button. All remaining hands are exposed at showdown; a fold win
does not expose hole cards. All-in runouts finish automatically when nobody has
a betting decision left. No wagering into a dry side pot is offered.

The `dealer` option defaults to `players`: the button seat chooses the shuffle
and deals. With `dealer=house`, a persistent automatic dealer uses `shuffle`
(default `uniform`); the button still rotates for betting. `cut=true` defaults
to the previous funded seat, with 4-48 cards permitted. `cut=false` explicitly
disables this table procedure.

Other options are `stack` (1000), `small-blind` (5), `big-blind` (10), individual `ante`
(0) and maximum `hands` (10). Blinds stay fixed. There are no rebuys, rake, cash
withdrawals or tournament payouts. Stop at the hand limit or one funded seat;
final stacks define tied rankings. Hole cards, remaining stock and burns stay
private while a decision is pending.

## Ochko and Blackjack

Ochko and blackjack are separate modules, not interchangeable value tables.
Ochko conventions vary; compare the [36-card profile](https://www.keft-games.ru/help/bj/rules)
and [21 variants](https://meetroom.io/games/twenty-one).
The implemented Ochko table deals one card per participant, including its human
banker. J/Q/K count 2/3/4, numbered cards retain value and an ace initially counts
11. Players act clockwise after the bank; the bank draws last. Ordinary wins pay
1:1. Two aces and immediate 21 are configurable automatic wins, settled with the
round. By default, equal ordinary totals favour the bank.

| Ochko option | Default |
| --- | --- |
| `ace-low` | `false`; optionally reduce a busting ace to 1 |
| `golden-aces` | `true`; two aces win immediately |
| `instant-21` | `true`; player 21 wins before the bank draws |
| `ties` | `bank`; alternatively `push` |
| `rotate-bank` | `true`; rotate to the next sufficiently funded seat |

Blackjack follows the US hole-card profile described by
[Pagat](https://www.pagat.com/banking/blackjack.html): faces count ten, aces one or
eleven, naturals pay 3:2 and equal totals push. The house peeks before player
decisions; insurance against an ace pays 2:1. A split ace gets one card and cannot
be resplit; split 21 is not a natural. Doubling adds one card and ends that hand.
Late surrender loses half the original stake. Optional actions require enough
player funds and free bank cover.

| Blackjack option | Default |
| --- | --- |
| `bank` | `100000` virtual chips of finite house capital |
| `decks` | `6`; 1-8 subject to table capacity validation |
| `hit-soft-17` | `false` |
| `max-split-hands` | `4`; 1-4 |
| `double-after-split` | `true` |
| `split-tens` | `true`; permit different ten-value ranks |
| `surrender` | `true` |
| `insurance` | `true` |

Both use `stack=1000`, `hands=10`, `min-bet=1` and `max-bet=100`. Stakes are whole
chips; half-chip payouts are exact. Each wager reserves its maximum bank
liability before any cards are exposed. The finite bank can limit later wagers,
splits, doubles and insurance. Sit-outs and seats unable to stake are skipped.
`bank-policy=first_come` preserves first-come allocation. The optional
`reserve_minimum_for_pending_seats` policy protects each later funded seat's
minimum wager before accepting the current stake. Blackjack requires at least
three half-chip units per minimum whole-chip wager and funded seat; Ochko needs
two. Sitting out releases unused protection. Splits, doubles and insurance still
need their own available coverage. Each new round rechecks the exact bank balance;
Ochko rotation skips bankers unable to cover the funded roster.

A betting checkpoint must contain every seat in order from the current
actor onward. The engine skips an underfunded participant when their turn
arrives. Insurance follows the remaining bettors in order, excluding sit-outs
and players who already decided. Restoring a shortened queue cannot increase
the current player's maximum wager.

The human banker in Ochko chooses a shuffle; Blackjack uses its configured
`shuffle` (default `uniform`). Both default to `cut=true`, permitting 1 through
pack/shoe size minus one cards. Ochko offers the cut to the previous seat;
Blackjack rotates the offer across participants at each new shoe. `cut=false`
skips that step. Ochko reshuffles each round. Blackjack defaults to
`continuous-shoe=true`: completed hands enter the discard tray and the next round
draws from the remaining stock. `penetration=75` places a logical cut card after
floor(75% of the cards); reaching it triggers a shuffle only before the next round.
The marker is metadata, not a playable card. An earlier shuffle occurs if the
remaining low-ace point sum cannot guarantee a full round at the configured
player/split limit. This reserve is deliberately conservative: each completed hand
consumes at most 31 such points. `continuous-shoe=false` selects per-round
shuffling. Checkpoints validate physical IDs across all rounds of each shoe,
including the discard tray. Setup rejects a shoe
too small for the table and split limit, rather than running out mid-round.

Blackjack player hands are public; the bank's hole card remains hidden until
settlement. Ochko hands remain private until settlement, except announced busts
and automatic wins; the banker can always see their own hand. Scores distinguish
available chips from settled bankroll/profit.

## Implementation and verification

Production families live in `games/Durak`, `games/Preferans`, `games/Holdem` and
`games/TwentyOne`. Configuration belongs to their module definitions; calculators
are separate from actions and presentation. Their tests under `tests/Games`
exercise completed matches, restored continuations, private views, prohibited
actions and the scoring examples. The public CLI is tested across independent
processes by [`scripts/check-cli.sh`](../scripts/check-cli.sh).
