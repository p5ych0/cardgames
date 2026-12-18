# Long-lived workers and concurrent sessions

A static method does not inherently share game state. Pure score calculations,
validation and named constructors can safely remain static. Mutable static
properties, static locals, globals, shared game objects and captured request state
can leak between sessions. Octane keeps the application in memory between requests;
see [Laravel's dependency-injection and memory guidance](https://laravel.com/docs/13.x/octane#dependency-injection-and-octane).

The runtime gives each session its own game, deck, dealer, random stream and
revision. It detaches a custom random factory's result before starting a game.
Detachment prevents shared mutation, not repeated sequences: a reused seed still
produces repeated randomness. Production factories should create fresh secure
streams; the default factory already does so.
Commands run against reconstructed candidates and commit validated state and
randomness together. A failed command commits neither. Projections operate on
copies. A session rejects an overlapping command, including a Fiber/coroutine
that enters while another command is suspended, and releases that guard on errors.

Dealing, play and banking mutations use instance services bound to the current
game for the duration of an operation. They do not retain games in a global cache
or create game/service reference cycles. Pure calculators remain static.

## Registering custom models

Keep an application-wide registry only when its registrations and dependencies
have the following lifetimes:

```php
use P5ych0\CardGames\Game\GameRegistry;
use P5ych0\CardGames\Games\Preferans\PreferansModule;

$registry = new GameRegistry([
    static fn (): PreferansModule => new PreferansModule(),
    static fn (): PreferansModule => new PreferansModule(leningrad: true),
]);
```

Factories run during registration to obtain metadata and again on every start
or restore. They must return a fresh module and a stable complete definition;
a different definition is rejected. Object registrations remain supported for
immutable, stateless modules. A factory returning a shared mutable module is a
contract violation, not an isolation mechanism. Modules must keep mutable game
state in the returned `Game` and its snapshot; reconstruction and validation must
not mutate retained module state or perform external writes.

Custom shuffle factories must create fresh strategies and consume only the
provided session random stream. Do not capture another session, request,
authenticated user, container scope or mutable random source. Shared clocks must
be stateless. Arbitrary third-party PHP code is trusted code, not sandboxed by the
registry; custom models must obey these same contracts.

Do not register a mutable `Session`, `Dealer`, deck or chip ledger as an Octane
singleton. Load/create a session for the requested game and authenticated identity.
The host is responsible for authentication, authorization and private-view routing.

## Persistence and concurrent commands

`Session::act()` protects one object; it is not a distributed lock. Use
`SessionStore::update()` around the complete load/check-revision/act/save transaction.
A database or Redis adapter must make the revision comparison and save atomic.
Do not perform independent load/act/save writes against the same saved revision.

`JsonSessionStore` uses non-blocking file locks by default and throws
`CheckpointBusy` on contention. Retry the entire transaction outside the callback,
using the application's queue/backoff policy; reread the revision before resubmitting
a stale command. Never spin or sleep inside a worker callback holding a lock.
The `waitForLock: true` constructor option is only for synchronous CLI/process
workers. It must not be used where a coroutine can suspend while holding the lock.
Lock files are published privately without changing the process's `umask`.

The JSON adapter still performs synchronous filesystem I/O and requires a private
local directory with reliable file locks and atomic rename/link support. It is
not a distributed store or a guarantee of non-blocking disk I/O under Swoole hooks.
Use an appropriate transactional server adapter for multi-host deployments.

## Verification boundary

Tests interleave independent sessions using PHP Fibers, reject same-session
reentrancy, release guards after failure, isolate custom RNG providers and module
factories, and check competing file-store instances and separate processes.
Bundled game tests restore checkpoints between commands and exercise distinct
profiles. These checks run in Docker Compose; they are not an end-to-end Laravel
Octane/Swoole/RoadRunner deployment test. The consuming application must verify
its own service bindings, coroutine configuration and persistence adapter.

See [engineering rules](../AGENTS.md) and [quality audit](QUALITY-AUDIT.md) for the
mandatory size budgets, negative tests and complete coverage gate.
