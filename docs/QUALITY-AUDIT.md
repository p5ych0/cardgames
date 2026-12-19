# Rules, tests and readability audit

This audit covers the bundled profiles and the shared model protocol. It does
not certify every regional convention as implemented. Executable rules, setup
options and model-specific restore checks define the supported profiles; the
[game rules](BUNDLED-GAMES.md) and [dealing policies](DEALING.md) describe them.

## Rule and test coverage

| Area | Verified behavior | Principal executable evidence |
| --- | --- | --- |
| Model protocol | Custom rosters, phases, actor-specific actions, hidden information, round and final scoring, exact fractions, ties and model-selected winners | `tests/Game/ProtocolValuesTest.php`, `tests/Games/ScoringConformanceTest.php`, `tests/Games/CouncilConformanceTest.php`, `tests/Games/DraftConformanceTest.php` |
| Commands and persistence | Input types and limits, stale revisions, failed-action rollback, private checkpoint permissions, concurrent updates and safe replacement | `tests/Game/`, `tests/Input/`, `tests/Storage/`, `tests/Console/`, `scripts/check-cli.sh` |
| Table lifecycle | Refund limits at first private deal, custom games without refund policies, disconnect and hold deadlines, private seat release, retry after rollback, repeated expiry | `tests/Table/CancellationBoundaryTest.php`, `tests/Table/TableConnectionTest.php`, `tests/Table/TablePolicyTest.php`, `tests/Table/TablePrivacyTest.php` |
| Local catalogue | All eight profiles through first action and restore, reserved-looking table IDs, single-snapshot scans and Fiber isolation | `tests/Table/TableReplayRegressionTest.php`, `tests/Storage/SegmentedCheckpointTest.php` |
| Blackjack balances | Dedicated house identity, historical account and seat validation, exact betting and insurance queues, underfunded seats | `tests/Table/TableBankTest.php`, `tests/Games/TwentyOne/BlackjackPendingCheckpointTest.php` |
| Worker isolation | Fresh module factories, detached RNGs, interleaved Fibers, seven simultaneous profiles, reentrancy rejection and non-blocking checkpoint contention | `tests/Game/WorkerIsolationTest.php`, `tests/Game/BundledWorkerTest.php`, `tests/Storage/CoroutineStoreTest.php` |
| Dealers | Personal first choice, keep/change, named custom strategies, automatic dealers, model-required cuts, replacement boundaries and saved histories | `tests/Components/DealerTest.php`, `tests/Components/DealerStateTest.php`, `tests/Games/DealingTest.php`, `tests/Games/DealerReplacementTest.php` |
| Randomness | Saved streams, deterministic fixed orders, repeated physical cards, engine exhaustion and no shuffle during restore/view | `tests/Runtime/`, `tests/Games/Preferans/PreferansCheckpointTest.php` |
| Durak | Throw-in windows, rank/suit defence, transfer capacity including circular transfers, replenishment, stock exhaustion and cumulative losses | `tests/Games/Durak/` |
| Preferans | Two/three/four players, scripted deals/cuts/moves, bidding, declarations, defence, dummy control, kitty tricks, score reconstruction and zero-sum settlement | `tests/Games/Preferans/` |
| Holdem | Button roles, blinds, burns, hand ranking, short raises, reopening, side pots, tied and odd-chip awards, fold privacy and all-in runouts | `tests/Games/Holdem/`, `tests/Games/DealerReplacementTest.php` |
| Ochko / Blackjack | Separate hand values and profiles, bank liability, natural payouts, insurance, splits, doubles, surrender, bankroll conservation and bank rotation | `tests/Games/TwentyOne/`, `tests/Games/DealerReplacementTest.php` |
| Resource composition | Conserved chips, numeric/symbol dice, cards, additions/transfers and shared rollback | `tests/Components/`, custom-model conformance tests |

Negative cases include malformed state shapes, unknown or removed shuffle IDs,
forged dealer assignments/preferences/cut limits, invalid phase transitions,
wrong actors, premature or repeated dealing, out-of-range cuts, malformed input,
duplicate physical cards and modified score caches. A full match that restores
at each decision boundary supplements focused tests of rule calculations.

Classes are assessed by executable behavior, not by requiring one test file per
class. Small value classes and projections are tested through public protocol
and game scenarios. The PCOV report includes all production source directories,
including unexecuted files. It measures executable line coverage, not branch
coverage or proof of complete game rules. The README reports measured results;
CI publishes the per-class HTML and Clover reports for inspection.

## Measured result

The 19 December 2026 Docker Compose gate passed with 900 tests and 7849 assertions,
no failures, errors or skipped tests, and 301 PHP files with zero rule violations.
Executable line coverage is 96.05% (4933/5136), rounded from Clover.
The local HTML report is `../coverage/run-gss19cardsfinal/html/index.html`.

The gate includes the 200-hand persistence test and CLI checks across separate
processes. See the [performance report](reports/PERFORMANCE.md) for local
listing and active-table measurements and the paired PHP shuffle runs. The
[18 December consolidated report](LOBBY-PLAYER-VERIFICATION.md) records the
earlier baseline across projects. The PostgreSQL and HTTP suites run separately.

Uncovered lines remain visible in the per-file HTML report. PCOV measures lines,
not branch coverage or proof of every game convention, filesystem failure or
deployed Octane configuration.

## Explicit profile boundaries

- Four-player Preferans supports the dealer's last whist decision, private inspection
  of one defender hand, takeover, open/closed control and score ownership. Other
  two-player traditions, five-player tables and undeclared club conventions remain
  outside these profiles.
- Durak has individual play, not partnerships, trump exchange or the traditional
  cut-offer trick. The optional ordinary cut is a separately configured house rule.
- Holdem is a finite table with fixed blinds and a moving button. It does not
  implement a complete tournament director, dead-button convention, rebuys, rake
  or cash settlement.
- Blackjack supports continuous shoes, a configured cut-card position, discards
  and a conservative round-capacity reserve. European no-hole-card rules and
  casino-specific dealer staffing remain outside the profile. Ochko retains the
  documented card values and banker rotation.
- Misdeals caused by a physical human dealer, marked-card disputes, authentication,
  network timing and tournament administration require separate models or adapters.

## Readability budgets and checks

The AST checker enforces strict types; parameter, property and return types;
explicit imports; strict comparisons; no mutable static/global state; at most 300 source lines per PHP file; and
at most 40 source lines per function, method or closure, including tests. The
function span includes its declaration and closing line. Mutation fixtures test
the exact 40/41 boundary as well as file size, type, import and comparison errors.
The measured largest PHP file is 266 lines; every function remains within 40 lines.
The checker rejected all 20 mutation fixtures. The 40-line limit is a project policy, not a requirement of PSR-12.

Long methods were divided into named operations for dealing, views/actions,
checkpoint validation, settlement and CLI routing. State and game variables use
descriptive names. Formatting review and size budgets supplement the rule checks; they
do not justify splitting one operation into arbitrary numbered fragments or
packing multiple statements onto one line.

Run `bash scripts/coverage.sh` for the complete Docker Compose gate: platform and
Composer checks, syntax, AST rules and mutation controls, PHPUnit/PCOV and CLI
flows across separate processes. No host PHP installation is required.

Worker lifetimes, factory contracts and persistence limits are documented in
[long-lived worker safety](WORKER-SAFETY.md). The durable contributor policy is
[AGENTS.md](../AGENTS.md).

## Waiting seat recheck

`WaitingHoldTest` uses the table clock to compare projected actions,
readiness, a failed start, a change of terms and a new participation across
the reservation deadline. A disconnected seat cannot leave until it reconnects.
A late reconnect releases the expired seat. `WaitingSeatReleaseTest` covers
the trusted host operation, including stale revisions and rollback. The host
owns room admission decisions and supplies the ineligible participants.

## Readiness after funding or access changes

The local tree based on `27a77c8` uses the same funding interval for command
validation and waiting actions. The optional roster admission callback lets
a host with external room policy suppress a stale start before maintenance.
The integration suite compares the service view, placement and action list
across the eight profiles. The HTTP suite checks both a raised minimum and
a blocked participant. A displayed action is a preview. Always revalidate
access, deadlines, controller and revisions at command time.
