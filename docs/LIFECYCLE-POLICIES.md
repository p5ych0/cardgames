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

- Returning original contributions requires a nonterminal model implementing
  `RefundableBeforePlay` and reporting a refundable state. A model wrapper must
  implement this policy itself or forward it to its inner game. Session revision
  zero alone cannot establish whether cards or commitments have been issued.
  When the policy permits a refund, the host skips the post-play cancellation
  policy.
- A deal can cross the refund boundary before the first player command.
  After gameplay begins, a model with `HandlesCancellation` handles the request.
  Without this rule, participating owners of competitive or profile-reserved
  tables cannot cancel or pause the game unilaterally. For other owners the
  table pauses and preserves the hand and reservations.
- A waiting seat that reaches the disconnect deadline releases its hold even
  when the hold remains valid. An active disconnect invokes `HandlesTimeout`
  at its deadline. Without it the table pauses. A reconnect before the next
  maintenance sweep processes the same deadline in the command transaction.
- A successful timeout is recorded per player and disconnect deadline in the
  private match checkpoint. Checkpoint arrays detach caller references, and invalid
  timeout identities or deadlines are rejected on restoration. Repeated expiry
  sweeps do not apply a handled timeout twice. A new
  disconnect after reconnection permits a new event. The seat remains disconnected
  until verified reconnection; handling a timeout does not restore its controller.
- Schedulers can check `Table::expiryDue($now)` within the transaction before
  issuing an expiry command. It includes waiting holds, waiting disconnects and
  outstanding running-match timeouts. It excludes paused or settled matches and
  already handled deadlines. An idle system expiry preserves the table revision
  and still requires a matching expected revision.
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
