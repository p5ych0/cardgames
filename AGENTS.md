# CardGames

## Engineering rules

- Inspect the working tree first. Preserve unrelated work and stay within the
  requested repositories. Reuse existing contracts and cohesive implementations.
  Validate input at the boundary. Keep adapters, business rules, persistence
  and serialization separate. Remove dead code and unused imports from changes.
  Name domain constants. Explain non-obvious constraints in comments.
  Never swallow errors.
- Use PSR-12, `declare(strict_types=1)`, typed parameters, returns and properties,
  strict comparisons and explicit `use` imports, including exceptions and attributes.
  Mark scalar secrets with `#[SensitiveParameter]` on contracts and implementations.
  Keep credentials and private state out of logs, examples and test artifacts.
- Limit each PHP file to 300 physical lines and each function, method or closure
  to 40, including declaration and closing lines. Include tests and scripts.
  Never pack statements, split code into arbitrary fragments, raise limits or
  suppress findings. Recheck after formatting. Extend the mutation tests in
  `scripts/check-rules.php` when changing a rule in `scripts/rules.php`.
- Use instance services with explicit dependencies for mutable work. Static
  helpers may perform pure calculations or construct values. No mutable static
  properties, function-local statics, globals or mutable state shared across
  requests, jobs, sessions or Swoole coroutines.
- Write repository documentation, reports and examples in English. Preserve
  versions. Do not add migrations or compatibility paths for old snapshots.
- Group related writes in one transaction. Nested services join the caller's
  transaction and never commit it. Follow the documented lock order. Never
  suspend a coroutine or call a provider inside a transaction.
  Schedule notifications after the outer commit. Enqueue durable external work
  in the same transaction via an outbox.

## Sessions, games and tables

- Keep the engine independent of GameLobby, GamePlayer and Laravel. Use CardDeck
  and narrow ports for external funding and storage. Keep typed money and
  lifecycle results. Preserve protocol and rules version 1.
- Each session owns its deck, dealer, dice, chip ledger and random streams.
  Factories must return fresh modules with stable definitions. Shared modules
  and clocks must be immutable. Avoid shallow copies and closures capturing
  another session. A failed or stale command must leave cards, scores, random
  streams and revisions unchanged. Restoration consumes no randomness.
- Require `uniform` and server-created secure streams on competitive tables and
  any table reserving profile funds. Enforce this on creation and restoration.
  Limit manual shuffles to friendly play without reservations. Test Hindu with
  and without a cut. Compare identical packs and pass counts across cut modes.
  Do not claim uniformity from shuffle diagnostics.
- Preserve distinct profile rules and locked rosters through play and recovery.
  Apply transfer-first only to transfer Durak. In Blackjack keep the server-derived
  house account separate from the owner's personal funds. Validate the remaining
  betting queue, insurance eligibility and legitimate short-stack skips on restore.
- Allow automatic pre-play refunds only when the model explicitly permits them.
  Revision zero can already include private cards. Check disconnect and reserve
  deadlines independently under lock. Repeated maintenance must be idempotent.
- Separate table IDs from storage metadata. Validate manifests and checkpoint
  segments before use. Page public summaries in stable ID order without loading
  every private checkpoint. Keep detail reads strict and private.
- Test physical-card conservation, exact intermediate and final scoring, dealer
  transitions, custom shufflers, private views, stale and concurrent commands,
  cross-session isolation and checkpoint continuation. Include wrapper paths.

## Verification and publication

- Reproduce defects before fixing them. Check the test expectation against the
  contract. Cover valid, invalid and boundary cases in PHPUnit. Show that the
  regression fails before the fix and passes afterwards. Never delete, skip or
  weaken tests to obtain a passing result.
- Use Docker Compose for PHP, Composer, examples and tests. Use the repository's
  configured `p5ych0/php-cli` image and its PCOV derivative for coverage.
  From this directory run `bash scripts/check.sh` for the regular suite
  and `bash scripts/coverage.sh` for the full pre-publication check including
  lint, rules, rule mutations, PHPUnit and PCOV. The suite also exercises the CLI.
- For shuffle or table-read changes use the relevant benchmarks in
  [the performance report](docs/reports/PERFORMANCE.md).
- For performance changes compare equivalent results on the same data, image
  and workload before and after. Record sample sizes, timings and peak memory.
- Keep package tests runnable from an independent checkout. For cross-package
  behavior, run the PostgreSQL suite and demo in `gameLobby/integration` and
  HTTP restart checks in `gameOctane` in the suite workspace. Follow each
  directory's instructions and record the source revisions.
- Report the tested revision or local changes, commands, test and assertion counts,
  failures, skips, PCOV line coverage and any unverified conditions. Distinguish
  line coverage from branch coverage and local checks from deployment evidence.
- Review the full diff independently against the original requirements before
  delivery. Search for the same defect in related paths, verify fixes and repeat
  affected checks after changes. Use a separate reviewer when authorized.
- Check the working tree again. Commit only work within scope. Push only on
  explicit user instruction. Authorization to publish code does not authorize
  version changes, tags or releases. After pushing, verify the remote commit
  and CI results for that exact revision.
