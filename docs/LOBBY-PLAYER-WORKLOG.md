# CardGames, gameLobby and gamePlayer implementation log

Follow-up: all three compliance-audit findings are resolved. The final regression results below supersede the original open findings; earlier stage measurements remain historical.

Source specification: `/home/ck/Documents/ChatGPT/Programming/CODEX-CardGames-Lobby-Player.md` (read completely, 322 lines).

## Constraints and baseline

- Work order: A, B, T, P, L, I, H. F (`continuous_table`) is explicitly deferred and must be rejected.
- No migrations, version changes, publications or changes to unrelated projects.
- New project targets: `/home/ck/Work/gameLobby` and `/home/ck/Work/gamePlayer`.
- Long-lived workers/Octane are a design requirement across all projects. No shared mutable game/request state; transaction and provider lifetimes are explicit.
- CardGames baseline: `0639af24c1cb7bb763f6b112685c2e12642c74a1`; working tree clean. Both new project paths were absent.
- Baseline command: `COMPOSE_PROJECT_NAME=cardgames-lobby-baseline bash scripts/check.sh`; passed: 642 tests, 6853 assertions; rules and CLI passed. Log `/tmp/cardgames-lobby-baseline.log`.
- Isolated editing tree: `/tmp/cardgames-lobby-nkt_ypsh`; install guarded changes in target projects after verification. Do not publish.

## Stage status

- A: implemented and verified. All 13 audit cases pass; rollback, long-match persistence and performance reports are below.
- B: implemented and verified. Immutable per-table catalogs, secure registry factories and all 27 PHP shuffle series are complete.
- T: complete; persistent table lifecycle, funding, privacy, banking, storage and CLI gates passed.
- P: complete; independent clean Compose/PCOV gate passed.
- L: complete; independent clean Compose/PCOV gate passed, including individual entry intervals.
- I: complete; clean PostgreSQL checks, PCOV and demo passed with actual process races and live Swoole ownership checks.
- H: complete; immutable individual stacks, admission bounds, unequal pots, net ranking, reconnection and exact financial integration passed.

## Verification boundary

No baseline or external audit result counts as a verification of new implementation.
Actual Octane deployment has not been tested. Record unavailable checks explicitly.

## A1 evidence before fixes

`vendor/bin/phpunit tests/Games/TableAuditTest.php` in the isolated Compose container
ran against unchanged production code: 13 tests, 24 assertions, exactly six
expected failures and seven passing controls. The historical-cut test reaches
hand 2 using an unopposed contract. The other preconditions were confirmed.
Evidence: `docs/reports/audit-before.log`.

## A and B verification

- Full clean-copy Docker Compose gate: `COMPOSE_PROJECT_NAME=cardgames-lobby-check bash scripts/check.sh`, passed 709 tests / 7054 assertions, source rules, rule mutation tests and both CLI suites. Log: `/tmp/cardgames-lobby-check.log`.
- Follow-up restricted-catalog tests include a friendly catalog containing only Hindu; defaults now select an allowed strategy. Protected restore rejects historical nonuniform choices.
- True 200-hand matches passed before and after session-local history memoization. Independent final-score and terminal-action checks passed. No private sample/checkpoint content was copied to the repository.
- Reproducible timing, exact lock-held duration, sizes and all shuffle series: `docs/reports/PERFORMANCE.md` and adjacent JSON reports.
- Hindu candidate improved both specified pooled deviations for all three deck sizes; the existing ID now uses 35 passes and packets 1-12. It remains unavailable in competitive/profile-reserved play.
- New storage cases cover explicit pretty export, compact checkpoints, 9-player Holdem, maximum-length identifiers, bounded private segments, truncation, missing segments, path traversal and duplicate segments.
- Current source rule check: 194 PHP files, zero violations (before the T banking extension).
- Final PCOV and full post-integration gates remain pending; no existing coverage badge is treated as evidence for these edits.

## Quality and worker requirements

The user's additional Octane and exceptional-quality requirements are mandatory.
Portable backend rules were checked against the current Strumok sources:
`/home/ck/Work/strumok/.github/instructions/backend.instructions.md`, PHP/Laravel,
layering and transaction sections; `/home/ck/Work/strumok/.github/copilot-instructions.md`,
Engineering Discipline. This package retains its stricter 300/40 limits and its
specified P5ych0 namespaces. `AGENTS.md` and `docs/OCTANE.md` record the ownership,
imports, sensitive parameters, dependency and transaction requirements.

## T banking-policy increment

- Added separate first-come and guaranteed minimum-cover policies to both banking games. Configuration, stake acceptance, projected maxima, future rounds, banker rotation and historical validation use the same instance policy.
- Targeted affected suite: 64 tests / 192 assertions. Additional split/double/insurance and forged-history cases: 4 tests / 15 assertions. Rules: 198 PHP files, zero violations.
- `GameRegistry::validateSetup` provides shared option/roster validation without RNG creation.
- Persistent Table objects, stores, funding port, CLI and integration are still pending.

## T configuration increment

- Added immutable table configuration, modes, visibility/start policies, verified actor context, external identifier validation and exact funding values.
- Table normalization exposes feasible discrete roster sizes, rejects contradictory fixed stacks and required dealing options, hides transfer-first for ordinary Durak, and warns about an ante exhausting the stack.
- Configuration regressions: 9 tests / 20 assertions; shared validation regressions: 2 tests / 6 assertions. Source rules: 210 PHP files, zero violations.
- Tested increments have been installed locally in `/home/ck/Work/cardgames` using a hash-guarded installer. No commits, version changes, migrations or publications were performed.

## T lifecycle and standalone verification

- Implemented typed seats, persistent tables, frozen per-match mappings, verified controllers, targeted expiring/revocable invitations, readiness, configuration reconfirmation, disconnect/reconnect, expiry, pause/recovery, draining and settlement.
- Financial operations share the store's exact transaction owner. The funding port is never called by practice or score-only play. Tests cover rollback after reserve, activation and first payout, and insufficient house-bank failure without a partially created session.
- Holdem exposes structured authorized views and separate per-hand readiness. Busted participants cannot advance. Typed final model balances and exact scores are mapped back to external player identities. Persisted pending payouts are recomputed, including conserving-but-forged results.
- Cancellation eligibility is an optional game-model capability, computed from validated state rather than inferred by the table wrapper from action names.
- Memory storage detaches data and rejects cross-Fiber reads of unfinished transactions. Local file storage atomically saves the table and private session together. Existing SessionStore uses the shared private-document implementation and remains available.
- Added a standalone table CLI and English `docs/TABLES.md`; its executable smoke test is part of Composer integration checks.
- Affected model/storage/table regression: 417 tests / 6524 assertions, passed in Docker; CLI smoke passed. Latest table-only suite after house-bank cases: 42 tests / 168 assertions. Current source rules: 278 PHP files, zero violations.
- Final full Compose/PCOV gate is still scheduled after P, L, I and H. Actual Octane deployment remains untested.

## P independent player package

- Created `~/Work/gamePlayer` with typed profiles, trusted action targets, exact-unit double-entry accounting, reservations, immutable settlements, transfer intents/outbox/provider reconciliation and two authorized histories.
- Providers are registered trusted objects; no provider I/O occurs inside the caller's transaction. Replayed requests, callback identities and contradictory late results are tested.
- Independent clean-copy Compose/PCOV gate: 45 tests / 164 assertions; 112 PHP files, zero violations; 20 checker mutation fixtures. Line coverage 93.68% (785/838).
- English README and local verification report are included. No actual Octane deployment was exercised.

## L independent lobby package

- Created `~/Work/gameLobby` without runtime dependencies on either game package. Implemented typed engine descriptors, property/player rule scopes, domain intersections, independent room quotas and private invitations.
- Engine creation and placement share a transaction. Active match terms remain frozen; waiting consent is invalidated by changes. Draining retains quota until final completion.
- Independent clean-copy Compose/PCOV gate: 53 tests / 228 assertions; 94 PHP files, zero violations; 20 checker mutation fixtures. Line coverage 92.88% (652/702).
- Tests use distinct slot, roulette and card-contract fixtures; these do not count as integrated CardGames or financial execution. Stage I is the PostgreSQL cross-package control implementation and remains in progress.

## I PostgreSQL integration

- Added an independent integration root under `gameLobby/integration`, composing all three packages through one request/job-owned PostgreSQL unit of work. Core packages remain independent.
- Added private text checkpoints, indexed table/seat identities, database uniqueness, command receipts, controller ownership, immutable settlement jobs and recoverable provider transfers.
- Fresh Compose checks passed before H: 32 tests / 164 assertions, lint, zero rule violations and 20 checker mutations. The clean demo completed the 600/600 Holdem flow, settlement, withdrawal and idempotent replays.
- Real two-process races cover quota, seat, balance, start, settlement and expiry. Faults cover engine creation, reserve, session persistence, first payout, commit and lost responses. Private Preferans completes without wallet entries.
- Actual Swoole coroutine ownership and Fiber isolation checks pass. This is not a deployed Laravel Octane application.

## H individual Holdem contributions

- Added an immutable, reference-detached `InitialStacks` value and model setup normalization capability. Equal stacks derive the same map; individual allocation excludes the automatic scalar default. Restore requires and validates the frozen map without changing protocol version 1.
- Added typed table buy-in intervals and explicit per-seat choice. Reservations, activation, settlement and history use each actual contribution. All hands conserve the initial total, including participants below the admission minimum.
- Net gain determines ranking and appears in structured projections and score components. Scripted regressions cover 400/750/1000, partial all-in, multiple side pots, ties, uncalled returns, rotation, cut restoration, reconnect and zero ending stacks.
- PostgreSQL H scenarios passed: 3 tests / 32 assertions, including atomic rejection at 399/1001 and a 2150-chip conserved settlement after application reconstruction.

## Final gates and installation

- CardGames exact final `bash scripts/check.sh` and `bash scripts/coverage.sh` passed: 805 tests / 7411 assertions, 285 PHP files, zero violations, 20 rejected checker mutations and all CLI integrations.
- CardGames line coverage: 95.53% (4725/4946); report `coverage/run-hs4rcpQi/html/index.html`.
- GamePlayer: 45 tests / 164 assertions, 112 checked files, zero violations, 93.68% (785/838).
- GameLobby: 54 tests / 238 assertions, 94 checked files, zero violations, 92.88% (652/702).
- PostgreSQL integration: 35 tests / 196 assertions, 79 checked files, zero violations, 86.01% (750/872). Final clean demo passed with exact final 2790/3010 CHIP units and zero holds.
- Final ownership review detached externally referenced setup values and memo results, bounded cyclic input, rejected a changed active practice contribution, and exposed each chosen contribution before consent.
- Guarded installation preserved unrelated changes in `~/Work/cardgames`, `~/Work/gamePlayer` and `~/Work/gameLobby`. CardDeck remained unchanged at aec9e01a4d83c77555980d21535ef0a60a4f79ac.
- No migrations, package/protocol version changes, commits, pushes or publication. See `docs/LOBBY-PLAYER-VERIFICATION.md` for remaining explicit scope boundaries.

## Compliance audit fixes - final verification

All three findings are closed; see `PLAN-COMPLIANCE-AUDIT.md` and `LIFECYCLE-POLICIES.md`.

- cardgames: 826 tests / 7479 assertions; 292 PHP files, zero violations; PCOV line coverage 95.63% (4792/5011).
- gamePlayer: 45 tests / 164 assertions; 113 PHP files, zero violations; PCOV line coverage 93.70% (788/841).
- gameLobby: 54 tests / 238 assertions; 95 PHP files, zero violations; PCOV line coverage 92.91% (655/705).
- gameLobby/integration: 45 tests / 251 assertions; 88 PHP files, zero violations; PCOV line coverage 87.67% (775/884).

All four Compose/PCOV gates and the clean integration demo passed. Reports are listed in `LOBBY-PLAYER-VERIFICATION.md`. No migration, version change, commit or publication. Actual deployed Octane remains untested.

## Full re-audit and real Octane deployment

The complete plan was reviewed again; see `PLAN-ACCEPTANCE-MATRIX.md`. Two additional
issues were reproduced and fixed: exact committed start replay must not revalidate
later guest access, and dependency resources must resolve from Composer metadata
when the integration is installed below another root. New-start and private-response
authorization remain enforced.

Fresh Compose/PCOV gates passed: CardGames 826/7479 (95.63%), GamePlayer 45/164
(93.70%), GameLobby 54/238 (92.91%), integration 47/255 (87.75%). The clean integration
demo passed. Historical timing/shuffle artifacts were reviewed, not rerun.

The new sibling `gameOctane` deployed actual Laravel 13.48.0 / Octane 2.28.0 using
the user's PHP 8.5.11 / Swoole 6.2.3 image. The final gate passes 9 HTTP tests / 428
assertions, scoped identity/connection reuse, real HTTP concurrency and a container
restart with exact private state/RNG preservation. This supersedes the earlier
statements that actual Octane was untested, only for this tested configuration.
See the host's `docs/VERIFICATION.md` for limits and saved reports. No migrations,
existing versions, commits, CardDeck changes or publications.
