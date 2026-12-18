# Plan compliance review - 2026-12-18

## Later complete re-audit

`PLAN-ACCEPTANCE-MATRIX.md` records the subsequent full review and two additional
closed findings. `/home/ck/Work/gameOctane/docs/VERIFICATION.md` supersedes the
historical untested-Octane boundary below for its tested default Swoole setup.

## Resolution

All three findings below are fixed. The original review and failing reproductions
are retained as historical evidence. The new results supersede their open status;
see [final verification](LOBBY-PLAYER-VERIFICATION.md) for exact counts and artifacts.

- Current room access is checked for every participant under room, item and
  participant locks before any activation. `RosterAccess::require` and
  `StartAuthorizer` integrate this into the gateway. Revocation and expiry tests
  verify that the entire database digest, waiting holds and session remain intact.
- Each core memory adapter now identifies its owner by process, Swoole coroutine
  and Fiber. Live Swoole regressions reject foreign reads, writes and nested
  transactions, preserve same-owner nesting and verify recovery after rollback.
- Optional `HandlesTimeout` and `HandlesCancellation` model capabilities run on
  detached, validated session candidates. Tests cover continued play, terminal
  balances and exact scores, checkpoint restoration, duplicate expiry, round
  consent, authorization and failure rollback. Owner cancellation is exposed in
  table actions. Maintenance atomically schedules terminal settlement work.

Both original `PlanComplianceTest` reproductions now pass. Integration tests also
exercise custom timeout and post-play cancellation rules through PostgreSQL,
including exact payouts and a failure between the automatic move and commit.
No release/protocol version, migration, commit or publication was introduced.

## Original review verdict

The initial implementation was substantial, but its unconditional completion
statement was not justified: two new negative tests failed and one custom-policy
extension was missing. Production code was not changed during that review.

## Original findings (resolved above)

### High: start does not recheck every participant's room access

Plan I2.3 requires rejection if any participant loses the right to start.
In a private Preferans room, all three participants can join and confirm readiness.
After the owner revokes one guest's invitation, the owner can still start the match.
The guest can no longer access that room, leaving a started match without an
authorized participant able to act.

`gameLobby/integration/src/Player/ProfilePolicy.php::require` checks profile status
and the frozen entry requirements, but not the current room invitation. The room
authorization in `CommandAccess::require` checks the command sender, not the roster.
`gameLobby/src/Catalog/RoomManager.php::revoke` does not invalidate that roster's
readiness. All participants need current room authorization inside the start
transaction, including invitation expiry/revocation.

Reproduced by `PlanComplianceTest::testRevokedGuestCannotBeStartedByTheRoomOwner`:
the expected refusal was absent.

### Medium: core in-memory ownership guards do not identify Swoole coroutines

`cardgames/src/Table/MemoryTransaction.php::requireOwner`,
`gameLobby/src/Storage/MemoryTransaction.php::requireOwner` and
`gamePlayer/src/Storage/MemoryStore.php::requireOwner` compare only PHP Fiber objects.
In the supplied PHP/Swoole runtime, separate Swoole coroutines both pass that check.
An overlapping callback on the same adapter is treated as nested transaction work.

Reproduced for all three adapters by
`PlanComplianceTest::testCoreMemoryAdaptersRejectAnotherSwooleCoroutine`.
This is conditional on sharing one adapter across coroutines: request-scoped,
separate adapters remain the documented safe usage. The PostgreSQL PgUnit guard
does check process, Fiber and Swoole coroutine identity; its existing test passes.
Do not generalize the integration's Swoole result to every core storage adapter.

### Medium: custom timeout/cancellation policies are only partially supported

Plan T1.6 and T1.7 describe model-defined timeout and post-action cancellation
policies, with pause as the fallback when the model supplies no policy.
`cardgames/src/Table/TableSeating.php::expire` unconditionally pauses a running
table after a disconnect timeout. `TableLifecycle::cancel` unconditionally pauses
after gameplay. There is no model capability/delegation for these two policies.
The fallback is implemented, but the extension path is not. This finding is based
on source inspection, not an additional executable custom-model regression.

## Verification performed in this review

Read the supplied plan, inspected contracts, implementations, tests and existing
reports, then copied the projects to `/tmp/cardgames-plan-audit/Work` without Git,
vendor or coverage directories. Added only the two audit tests in that copy.

Ran the integration `scripts/check.sh` with all three source overrides pointing to
that copy and CardDeck pointing to the unchanged local checkout. Composer strict
validation, clean installation, platform checks, lint, all rule checks and the 20
checker mutation controls passed. PHPUnit ran 37 tests / 198 assertions: the
existing 35 passed and the two new audit tests failed, with no test errors.
The isolated Compose database was removed by the runner. Log: `/tmp/cardgames-plan-audit/results.log`. The executable audit tests are retained at `/tmp/cardgames-plan-audit/Work/gameLobby/integration/tests/PlanComplianceTest.php`.

The main repositories' test suites were not modified. Their previous full PCOV
reports remain historical verification of their covered scenarios, not evidence
that these newly discovered cases pass. No fresh full CardGames benchmark or full
four-project PCOV run was performed during this review.

## Stage assessment at the original review

| Stage | Assessment |
| --- | --- |
| A | Audit cases, pot reconstruction, private persistence and long-match tests are present; prior full-gate evidence inspected |
| B | Restricted secure uniform policy, Hindu parameters, deterministic tests and PHP measurement artifacts are present |
| T | Implemented with the custom timeout/cancellation extension gap above |
| P | Independent profiles, ledger, reservations, providers and histories are present; memory ownership caveat above |
| L | Independent engines, policies, quotas and private rooms are present; revoked-seat start is not adequately coordinated with I |
| I | Existing integration scenarios pass; new revoked-guest start regression fails |
| H | Typed individual allocations, bounds, net ranking, pots and conservation tests are present; existing integration tests pass |
| F | continuous_table rejection is intentional and required, not missing work |

Actual deployed Laravel Octane, real payments and roulette/slot gambling mathematics
remain outside the verified scope. The review made no migrations, version changes,
commits or publications.
