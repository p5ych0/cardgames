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

The Docker Compose/PCOV gate passed with 642 tests and 6853 assertions, no
failures, errors or skipped tests, and 167 PHP files with zero checker violations.
Executable line coverage is 98.79% (3509/3552). All 86 classes containing
executable code were exercised; 83 have at least 95% line coverage. New module
registration, shoe lifecycle and dealer-whist classes have full executable line
coverage. The three classes below 95% are `DurakPlay` (93.27%), `JsonSessionStore` (85.39%), `PrivateLock` (73.68%).

Remaining uncovered lines include defensive game guards, filesystem failure/race
paths, a private cloning guard and the 32-bit-platform rejection. Normal execution
and malformed-input tests do not simulate every disk/locking failure. PCOV does
not measure branch coverage; these are explicit remaining verification limits.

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
The measured largest PHP file is 258 lines; the largest function is 40 lines.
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
