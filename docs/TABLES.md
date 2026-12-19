# Persistent tables

`TableService` manages a table independently of any one match. Empty tables have
no game session. Seats are numbered from 1; occupied seats are sorted and mapped
to `p1`, `p2`, etc. for each new match. External player identifiers may be numeric
or UUID strings. Every match and session receives a fresh ID, while the table ID
and increasing revision survive settlement.

Register trusted module factories through `TableRegistryFactory`, then construct
`TableRules`, `TableCodec`, a `TableStore`, and `TableService`. The bundled factory
is returned by `config/tables.php`. A `TableActor` must come from verified host
authentication. The local CLI's `--as` option is not authentication for a server.

## Accounting and transaction ownership

- `score_only`: no wallet, contribution or funding-port calls. Exact score
  fractions remain structured in the completed match result.
- `practice`: local chips, explicitly labelled in configuration and views. No
  funding-port calls; it does not change a player profile balance.
- `profile_reserved`: a `ReservationPort` is mandatory. Its `transaction()` must
  be the same object as the store's transaction owner. Join, activation, house
  bank and settlement must participate in that transaction. Provider network
  calls never belong in this port.

`fixed_stack` derives equal initial stacks from the contribution. Holdem also
supports `individual_buy_in`: `FundingTerms(mode, 400, 'individual_buy_in', 1000)`
admits explicitly chosen contributions from 400 through 1000 whole chips. A join
supplies `buy_in`; 399, 1001 and a missing choice are rejected before any seat or
reservation is created. The range belongs to the table, not the game.

Frozen seats generate a typed `InitialStacks` map by local ID, separate from
`GameSetup::options`. Checkpoints save this map. Individual mode does not insert
the automatic scalar default. A conflicting explicit scalar, incomplete roster,
contribution below the big blind or excessive total supply is rejected. Equal mode
derives the same map from its scalar stack. The ordinary game CLI cannot submit
arbitrary wallet allocations.

Holdem conserves the sum of initial stacks and ranks final **net chip gains**.
Contributions 400/750/1000 and returns 600/750/800 produce +200/0/-200; the largest
final stack is not the winner. Structured views expose initial stacks and net
values. Falling below the admission minimum during a match does not remove a
participant. Zero final returns remain in settlement.

Changing waiting terms releases holds and requires renewed consent. For example,
raising the minimum from 400 to 500 preserves a player's 400-chip choice for
display and leaves `leave` available. The projection omits `ready` until the
player leaves and joins with a valid amount. Both endpoints of the new interval
are inclusive. The command rechecks the contribution before creating a hold.
Conflicting stack options are rejected.
`continuous_table` is deliberately unavailable. Competitive
and profile-reserved tables permit only the secure uniform catalog; mandatory
dealing options are enforced on creation and restoration.

Funded Blackjack reserves the entire configured bank at start from
`HouseAccount::forOwner($ownerId)`. The host must provision and fund that
dedicated identity before play. The format is `house:` followed by the 64
lowercase hexadecimal digits of SHA-256 of the exact owner ID. Reserve this
namespace for treasury profiles. An authenticated player cannot select it as a
personal identity. A seated organizer uses a separate personal balance.
The checkpoint and payout must retain the original bank identity and amount.
Reservations and settlement entries enforce the account role against the seat.
Every chip-based Blackjack result requires one bank and at least one player.
When a table changes profile, restoration still validates the bank against the
table's immutable owner and the profile recorded for that match.
The bank receives its actual remaining capital, including any half-chip result.
Ochko's banker is already a seated participant. Final payments come from typed
`GameSettlement` balances, not winner or award lists. A persisted pending plan is
recomputed from the restored game before it can be paid. Settlement closes all
participations; a later match requires a new roster and new reservations.

## Lifecycle

Join creates the seat and hold atomically. Roster changes clear readiness. A
configuration change removes overdue seats, releases the other waiting holds
and clears all confirmations. Only a remaining participant's next explicit
`ready` reserves the new contribution. Start
requires every participant's consent, a permitted actual roster, current holds,
and the owner or the configured unanimous-start system policy.

For waiting tables, an optional request-scoped `canPrepare(Table, TableActor)`
callback checks host admission independently of capacity. The projection and
the command transaction consult it for join, ready, unready and start. This
allows a host to pause preparation while preserving leave and active play.
A full table can still offer ready. Lock the enclosing resource before calling
the command service and use the same read-only predicate for both paths.

A host can pass a request-scoped, read-only `canStart` closure to `TableService`.
It receives the current `Table` and returns a boolean. Use it to check admission
outside the engine, such as current permissions for every participant.
The projection calls it for an otherwise startable roster. Execution calls it
again inside the transaction. The host acquires the relevant placement and
participant locks before issuing the command. Preserve the same callback when
constructing a separate `TableProjection` for that host.

Waiting deadlines are exclusive. For a 600-second reservation made at time T,
an otherwise eligible roster can start at T+599. At T+600 and later the view
reports the expired seat as unready and omits its readiness controls and the
owner's start action, even before maintenance runs. Reading never moves funds.
The connected player can leave, or maintenance can free the seat. A fresh join
creates a new participation and hold. Neither `ready` nor a late reconnect
renews the old one. Activated holds remain reserved until settlement.

Game commands carry both table revision and session ID/revision. At Holdem hand
boundaries, every funded participant confirms `ready-next` for that match and
completed hand. This does not reserve again. Busted players cannot continue.

Disconnect reserves a waiting seat for a grace period (default 120 seconds).
At the deadline, expiry or reconnect removes the seat and releases the hold in
the same transaction. A live hold uses the release reason `disconnect_timeout`.
Only a hold that has reached its own deadline (default 600 seconds from
reservation) uses `expired`. A late reconnect returns a view without that seat
if the player still has access to the table.

On a private table, check the result type of `TableService::execute()`.
When a waiting player leaves or reconnects too late and their invitation is
no longer valid, removal and release still commit. The caller receives a
`SeatReleased` receipt containing just `id`, `revision` and the
`seat_released` flag. The owner and anyone with continuing access receive
the ordinary `TableView`.

During play, expiry and reconnect apply any due `HandlesTimeout` policy before
controller replacement. Games without a timeout rule pause for recovery. The
host must verify the new controller's identity. The previous controller loses
access to personal responses and commands. A trusted host may use
`TableService::disconnectParticipant` to start the grace period for an active
seat after an access revocation. The host controls permission to return.
Active leave records an intent without moving chips. Active close drains
through settlement and then closes.

`RefundableBeforePlay` is an optional model policy computed from validated state.
Holdem, Durak and Preferans allow cancellation with original contributions
during preparation of the first deal. Issuing private cards closes this window,
even at session revision zero. Blackjack and Ochko close it on the first bet
or sit-out. The trainer allows cancellation before distributing its first
cards. A model without this capability never triggers an automatic refund,
even at revision zero. After the refund boundary, `HandlesCancellation` rules may continue or
complete the match. Without them, a participating owner cannot interrupt
protected play. Other cancellations pause the match and preserve the state
and funds for recovery. Terminal games always use their actual result.
See [custom lifecycle policies](LIFECYCLE-POLICIES.md) for transaction, readiness
and settlement behavior.

## Projections and storage

`TableView` contains public seats, readiness, permitted roster sizes, current IDs,
authorized actions and the model's authorized `GameView`. Holdem provides typed
board, turn, pot, stacks, contributions, call amount and raise-to minimum. The
owner has no special access to players' hands. Projections exclude snapshots,
future cards, random keys, controllers, funding references and invitation tokens.

`MemoryTableStore` detaches all snapshots and rejects access to an unfinished
transaction from another process, Swoole coroutine or Fiber. `FileTableStore` commits tables and sessions as one
private document, using compact JSON, bounded segments, 0700 directories, 0600
files, nonblocking locks and atomic replacement. It is synchronous local storage;
use the integration database adapter for distributed workers. Do not suspend or
perform external I/O while a transaction or local lock is held. These tests do
not constitute an Octane deployment test.

The catalogue stores the ID map under `tables`. IDs such as `storage`, `segments`
and `tables` have no special meaning in that map. Use a new private directory
for this format. The adapter rejects flat catalogues. Local listing uses
`TableScan` to read a single committed snapshot and releases the file lock before
projecting it. A bulk scan cannot start during a write transaction. The
transaction owner can still use `TableService::list()` to see its working state
through the in-memory store. The [benchmark](reports/PERFORMANCE.md) measures
full listings.

## Local CLI

Set `CARDGAMES_TABLE_DIR` to a private directory. For example:

```sh
php bin/table.php create demo --as=owner --profile=holdem --players=2,3,4,5,6 \
  --mode=practice --buy-in=600 '--options={"dealer":"house","cut":false,"hands":1}'
php bin/table.php join demo --as=alice --revision=0 '--arguments={"seat":2,"invite":null}'
php bin/table.php join demo --as=bob --revision=1 '--arguments={"seat":5,"invite":null}'
php bin/table.php ready demo --as=alice --revision=2
php bin/table.php ready demo --as=bob --revision=3
php bin/table.php start demo --as=owner --revision=4
php bin/table.php show demo --as=alice
php bin/table.php list --profile=holdem --free=true
```

Use the returned session ID and revision in `act --arguments`, whose JSON fields
are `session_id`, `session_revision`, `action`, and `arguments`. `ready-next`
accepts `session_id` and `round`. Commands include `leave`, `unready`, `disconnect`,
`reconnect`, `close`, `cancel`, and trusted local `expire` / `settle` (without
`--as`). The original single-session CLI remains available.

`bash scripts/check-table-cli.sh` runs the executable lifecycle, privacy and
stale-command smoke test. It is included in the Composer/Compose gate.
