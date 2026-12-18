# Long-lived workers

The core has no Laravel dependency. Its ownership and transaction contracts also
apply to Octane, queue workers and other persistent PHP processes.

## Ownership

- Create or restore a separate `Session` for each match operation. Never register
  sessions, tables, decks, dealers, random streams or validation caches as worker
  singletons. Do not shallow-clone them.
- Immutable definitions and factories may be shared. Module factories must return
  fresh modules; captured values must not retain another match or request.
- `GameServices::copy()` detaches the random stream and validation memo.
  `GameRegistry::restore()` creates a fresh memo and validates the full history.
  An unchanged, already verified history may be reused only inside that session.
- Use scoped application services and repositories. A storage adapter must not
  retain the last loaded game or authenticated player. Local lock timings are
  adapter diagnostics, not game state.
- Never change process-wide `umask`, locale, timezone, environment, error handlers
  or default random generators while handling a game command.

## Transaction boundaries

One request owns its transaction and connection. Never share an active PDO
transaction between simultaneous coroutines. An adapter should acquire a
connection for the operation and release it in `finally` after commit or rollback.
Nested services participate in the existing transaction; they must not commit it.
The core memory adapters and PostgreSQL integration identify owners by process,
Swoole coroutine and Fiber. These guards reject accidental cross-owner access;
services and storage must still be scoped to one request or job.

Keep private game-state changes, revisions, command receipts, reservations and
outbox records in one transaction. External provider calls and notifications run
after the outer commit. A database transaction or filesystem lock must never span
provider I/O or an `await`/yield.

File-store callbacks are synchronous. The private checkpoint pointer is atomically
replaced after all bounded segments have been written. A reader validates segment
names, permissions, lengths and hashes before restoring the complete game.

## Randomness and projections

Protected tables use `TableRegistryFactory`, server-created secure random streams
and a catalog restricted to `uniform`. Test seeds and `OrderedShuffle` belong to
separate trusted test configuration. Request data cannot supply factories or RNGs.

Serve only `Session::view()` projections to participants and spectators. Checkpoints,
exports and performance samples contain hidden cards and private random-stream
keys; keep them outside responses, logs and public reports. Secret scalar parameters
use `SensitiveParameter` so exception traces do not reveal their values.

## Verification boundary

The suite checks session separation, rollback, restoration, reentrancy and repeated
operations in one PHP process. These checks do not establish that an application
has correct Octane container bindings. A deployment smoke test must use its real
worker configuration and repeated authenticated requests from different players.
A separate real Laravel Octane host now verifies the packages through HTTP in
`/home/ck/Work/gameOctane`. Its `docs/VERIFICATION.md` records the tested bindings,
worker reuse, simultaneous requests and actual restart. It uses default Swoole
HTTP coroutines disabled; this result does not apply automatically to other host
bindings or non-default coroutine configurations.
