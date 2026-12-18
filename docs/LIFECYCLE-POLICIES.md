# Custom timeout and cancellation policies

A custom `Game` may implement either or both optional capabilities:

- `Game/HandlesTimeout::timeout(string $playerId, int $deadline)` receives the
  game-local player ID and the expired disconnect deadline, in Unix seconds.
- `Game/HandlesCancellation::cancel()` handles an owner's cancellation request
  after gameplay has begun.

These are model rules, not public player action names. The table adapter verifies
that expiry comes from a trusted system context and cancellation comes from the
owner. It never accepts a client-supplied payout. The model decides whether the
match continues or becomes terminal and supplies the resulting state and scores.
A policy that rejects an event should throw an exception.

`Session::timeout` and `Session::cancel` restore a detached candidate, invoke its
capability, validate the new snapshot and commit the state, random stream and
session revision together. A missing capability returns `false` without changing
anything. Exceptions and invalid snapshots leave the original session unchanged.
Reentrant mutations and revision overflow are rejected, as are unknown timeout
players, invalid deadlines and policies invoked on a terminal game.

For example, a host-supplied two-player Holdem variant can implement timeout as a
legal fold by the disconnected actor. A different game may skip that player's
turn or complete a contract with a penalty. The wrapper supplies the event; only
the model decides whether such a move is legal and how it affects scoring. The
executable custom examples are `tests/Fixtures/LifecycleGame.php` and
`gameLobby/integration/tests/Support/TimeoutGame.php` in the integration workspace.

## Table behavior

- Before gameplay, cancellation still returns original contributions without
  invoking a post-play cancellation policy. `RefundableBeforePlay` remains the
  model's way to identify this boundary.
- After gameplay, a model with `HandlesCancellation` handles the request. Without
  that capability the table pauses and preserves the hand and reservations.
- Expired waiting seats release their reservations. An active disconnect invokes
  `HandlesTimeout`; without it the table pauses. Bundled games retain this pause
  fallback unless the host explicitly supplies a variant with a capability.
- A successful timeout is recorded per player and disconnect deadline in the
  private match checkpoint. Checkpoint arrays detach caller references, and invalid
  timeout identities or deadlines are rejected on restoration. Repeated expiry
  sweeps do not apply a handled timeout twice. A new
  disconnect after reconnection permits a new event. The seat remains disconnected
  until verified reconnection; handling a timeout does not restore its controller.
- Handled policies clear next-round consent. They cannot reuse readiness that was
  given for the state before an automatic move or cancellation decision.
- A terminal policy result goes through the ordinary `ProvidesSettlement` or
  score-only path. Exact balances, original contributions and conservation are
  validated before the table enters settlement. The integration schedules durable
  settlement work in the same transaction as expiry or cancellation.

The model and its factory are trusted host configuration. Capture policy choices
in the immutable setup or module definition, and use a fresh session-owned model.
The integration `Application` accepts an optional `TableRegistryFactory`; a host
can supply variants without mutable global registration. Its catalogue schema
still defines which profiles and options are publicly admitted.
