# Completed local verification

The findings in the [follow-up compliance audit](PLAN-COMPLIANCE-AUDIT.md)
are fixed and covered by new regressions. Final verification was performed on
2026-12-18 using PHP 8.5.11, PHPUnit 13.5.4 and PCOV 1.0.12.
The PostgreSQL reference application uses a fresh disposable PostgreSQL 17 database.

| Project | Tests | Assertions | PHP files checked | Rule violations | Executable line coverage |
| --- | ---: | ---: | ---: | ---: | --- |
| CardGames | 826 | 7479 | 292 | 0 | 95.63% (4792/5011) |
| GamePlayer | 45 | 164 | 113 | 0 | 93.70% (788/841) |
| GameLobby | 54 | 238 | 95 | 0 | 92.91% (655/705) |
| PostgreSQL integration | 47 | 255 | 88 | 0 | 87.75% (781/890) |

Every suite has zero failures, errors and skipped tests. Each checker rejected all
20 deliberate invalid fixtures and accepted clean boundary controls. Percentages
are rounded from Clover; PHPUnit's text summary truncates its displayed percentage.
PCOV does not measure branch coverage. Child race-process coverage is not merged.

## Reproducible commands

The final CardGames gate was `COMPOSER_PROCESS_TIMEOUT=900 bash scripts/coverage.sh`
through Docker Compose. It includes all quality checks, PHPUnit and the bundled-game,
interactive-host and persistent-table CLI flows across separate processes. An initial
parallel attempt exceeded the default Composer 300-second process limit. The override
affects only the test process timeout; code budgets and coverage checks are unchanged.

GamePlayer and GameLobby each provide `bash scripts/check.sh` and
`bash scripts/coverage.sh`; their clean-copy gates include Composer strict
validation, installation, platform checks, lint, AST rules and PHPUnit.

From `/home/ck/Work/gameLobby/integration`, run `bash scripts/check.sh`,
`bash scripts/coverage.sh` and `bash scripts/demo.sh`. All passed. Each invocation
proves the isolated database is empty before applying its baseline schema. The
scripts refuse arbitrary database destinations and remove only their own temporary
Compose resources. No migration or existing user-data operation is involved.

## Saved reports and implemented scope

- CardGames: `coverage/run-56rDAyfN/html/index.html` and adjacent Clover/JUnit reports.
- GamePlayer: `/home/ck/Work/gamePlayer/coverage/run-Z30IV9ln/html/index.html`.
- GameLobby: `/home/ck/Work/gameLobby/coverage/run-AMjYGsR8/html/index.html`.
- Integration: `/home/ck/Work/gameLobby/integration/coverage/run-CHpv1nLw/html/index.html`.

The table API, funding modes and lifecycle are documented in `docs/TABLES.md`.
Individual-contribution conservation before and after each scripted settlement is
recorded in `docs/reports/INDIVIDUAL-BUY-IN.md`. The PostgreSQL integration report
documents real process races, fault recovery, private views, provider reconciliation,
complete score-only Preferans, individual Holdem reserves and duplicate prevention.

The 200-hand Sochi persistence, exact scores, maximum-length identifiers and Hindu
shuffle measurements are recorded in `docs/reports/PERFORMANCE.md`. Performance
comparisons were measured during stages A/B, before H; they are not represented as
fresh post-H benchmarks. Final complete regressions still pass the long-match cases.

## Worker safety and explicit boundaries

All projects retain the 300-line PHP file and 40-line function budgets, explicit
imports, typed APIs and strict comparisons. Mutable static/global state is rejected.
Sessions, connections, caches, controllers and transactions are request/job owned.
Live Fiber and Swoole coroutine ownership tests pass, as do independent OS-process
database races and atomic rollback checks. A separate real Laravel Octane host at
`/home/ck/Work/gameOctane` now passes 9 HTTP tests / 428 assertions and an actual
container-restart probe. PHP 8.5.11, Swoole 6.2.3, Laravel 13.48.0 and Octane 2.28.0
were used. Sixty alternating authenticated requests reused one worker with sixty
separate scopes/connections. Simultaneous requests to two servers preserve seat
and fund uniqueness. Default HTTP coroutines remain disabled. See the host's
`docs/VERIFICATION.md` for artifacts and deployment boundaries.

`continuous_table` remains explicitly rejected as required by section F. Rosters
are fixed within a match; a persistent table accepts a new roster after settlement.
The reference payment provider, slot and roulette engines are test implementations.
Real payment integration and additional regional game conventions remain outside
this task; no placeholder classes were added for them.

Changes are installed locally in the requested sibling projects. CardDeck was not
changed. No migrations, release/protocol version changes, commits, pushes or
publications were performed. Remote CI was not triggered.

## Full plan re-audit

[PLAN-ACCEPTANCE-MATRIX.md](PLAN-ACCEPTANCE-MATRIX.md) maps every mandatory stage to
implementation and executable evidence. Two additional issues were closed: a
committed start receipt now precedes new-execution roster authorization, and
integration resources resolve correctly when installed as a Composer dependency.
The two new receipt regressions failed before the fix and pass in the fresh
47-test integration gate. The clean Octane deployment verifies dependency use.
Earlier Hindu/performance measurements were inspected, not rerun; they remain
clearly identified as historical results. The 200-hand functional regression was
rerun successfully in the fresh full CardGames gate.
