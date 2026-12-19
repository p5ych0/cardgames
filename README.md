[![CI](https://github.com/p5ych0/cardgames/actions/workflows/ci.yml/badge.svg)](https://github.com/p5ych0/cardgames/actions/workflows/ci.yml) [![Coverage](https://img.shields.io/badge/coverage-96.06%25-brightgreen)](#development-and-coverage)

# CardGames

[![PHP](https://img.shields.io/badge/PHP-8.5%2B-777BB4)](composer.json)
[![License: MIT](https://img.shields.io/badge/License-MIT-blue.svg)](LICENSE)

A terminal host for supplied game models, powered by
[CardDeck](https://github.com/p5ych0/carddeck). Models define the rules; the host
provides typed input, actor-specific views, transactional commands and private
session storage. Game models can live in separate Composer packages.

Seven playable profiles are included: **throw-in Durak**, **transfer Durak**,
**Sochi Preferans**, **Leningrad Preferans**, **No-Limit Texas Holdem**,
**Ochko (36-card 21)** and **Blackjack**. Each supplies its own rules, legal
actions, private views, intermediate scores and final results. See
[bundled game rules and options](docs/BUNDLED-GAMES.md) for the exact table
conventions, supported modifications and command examples.

The additional **deal trainer** uses 32 cards, three hands of ten and a two-card
talon. Practice one or several hands, deal round by round, pause, resume and
shuffle the next hand. The trainer counts progress; it is not a complete
competitive card game.

The [model contract](docs/GAME-MODEL-CONTRACT.md) now has executable types for
player constraints, setup and action inputs, participants, lifecycle, scoring,
results, compatibility, randomness and time. Contrasting test models exercise
team interrupts and cooperative hidden selections with custom cards and multiple
packs. The [survey of card-game families](docs/CARD-GAME-SURVEY.md) records the
requirements behind these boundaries. Only the documented bundled profiles are
implemented; the survey is not a list of available games. Network multiplayer
and reaction-speed input are not included.

Optional [chip and dice components](docs/COMPOSING-RESOURCES.md) let custom models
combine cards, integer resources and numeric or symbol dice in the same
checkpointed transaction. No additional Composer dependency is required.

## Requirements

The recommended workflow uses Docker Engine and Docker Compose v2 on Linux, plus
Bash. Host PHP and Composer are not required. Commands use an isolated Compose
project, a read-only source mount and your non-root UID/GID.

For native execution, install:

- 64-bit PHP 8.5 or later within the Composer constraint, with `ext-ds ^2.0`, `ext-json`
  and `ext-mbstring`.
- Composer 2 and a local POSIX filesystem supporting `flock`, file permissions
  and atomic rename within one directory.
- For development, the extensions required by PHPUnit, including DOM, XMLWriter,
  tokenizer and Phar; PCOV for coverage. Composer checks the complete requirements.

The Docker image is pinned in [docker-compose.yml](docker-compose.yml). The
coverage build adds PCOV in a separate image and preserves the base entrypoint.

## Quick start

```bash
git clone https://github.com/p5ych0/cardgames.git
cd cardgames
bash scripts/play.sh list
bash scripts/play.sh info trainer
bash scripts/play.sh new practice --game=trainer --players=3 --hands=2 --as=p2
bash scripts/play.sh play practice --as=p2
```

In the trainer, enter `deal` to deal two cards to each player or `finish` to
complete the current hand. After a hand, `next` shuffles the same physical pack
for another hand until the configured total is reached. `pause`, `resume` and
`abort` are model-defined actions. Menu numbers are also accepted.

`q`, `quit` and end of input detach the terminal. They do not pause the game's
clock or invoke a game action. Reconnect with the same `play` command.

`show` defaults to the spectator view. Select a participant explicitly to see
that player's information. For a fresh session, individual commands look like:

```bash
bash scripts/play.sh new scripted --game=trainer --hands=2
bash scripts/play.sh show scripted --as=p2
bash scripts/play.sh act scripted deal --as=p2 --revision=0
bash scripts/play.sh act scripted finish --as=p2 --revision=1
bash scripts/play.sh act scripted next --as=p1 --revision=2
```

Always use the revision displayed by the current view. Each successful action
increments it. Stale commands and retries with an already-used revision are
rejected; inspect the new view before choosing another action.

Each command runs in a disposable container. The wrapper installs the locked
production dependencies inside that container, so an uncached invocation needs
network access. Session files stay in the host's ignored `.state/` directory.
Use another name to start a fresh deal; creating an existing name never overwrites
its progress.

For native execution:

```bash
composer install --no-dev
php bin/cardgames.php new practice --game=trainer --hands=2 --as=p1
php bin/cardgames.php play practice --as=p1
```

## Commands

The supplied registry contains multiple models, so new sessions require
`--game=ID`. For example:

```bash
bash scripts/play.sh new duel --game=durak-transfer --players=2 --hands=3
bash scripts/play.sh new table --game=preferans-sochi --players=3 --pool=20
bash scripts/play.sh new poker --game=holdem --players=4 --stack=1000 --small-blind=5 --big-blind=10
bash scripts/play.sh new twentyone --game=ochko --players=3
bash scripts/play.sh new casino --game=blackjack --players=1 --decks=6
```

Use `show NAME` to read the public state and `To act` seat. Then use
`play NAME --as=pN` for that participant. In open Preferans defence, the acting
whister can control a different participant's hand; the view identifies both.
All stakes and balances are virtual game chips.

Both Preferans profiles accept `--players=2`, `3` or `4`. Two-player tables use
a dummy hand; four-player tables rotate the sitting dealer. Each hand begins with the dealer's `shuffle` choice (or `keep-shuffle`),
then a mandatory `cut` by the previous neighbour and `deal` by the dealer. See [Preferans rules and commands](docs/BUNDLED-GAMES.md#sochi-and-leningrad-preferans)
and [fixed-shuffle test scenarios](docs/DETERMINISTIC-SCENARIOS.md).

| Command | Purpose |
| --- | --- |
| `help` | Print usage; also the default with no command |
| `list` | List registered game models |
| `info GAME` | Describe versions, player limits, setup options, rules and required adapter capabilities |
| `new NAME [--game=ID] [--players=N] [--as=p1] [--key=value]` | Validate setup and create a session |
| `show NAME [--as=p1]` | Render a participant's view, or a spectator view when `--as` is omitted |
| `act NAME ACTION --as=p1 --revision=N [--key=value]` | Validate, apply and save one command |
| `play NAME --as=p1` | Collect model-defined actions and inputs interactively |

Session names contain 1-64 ASCII letters, digits, underscores or hyphens and start
with a letter or digit. Options use unique `--name=value` arguments. Exit codes
are `0` for success, `2` for invalid input or checkpoint format, and `1` for an
operational failure or rejected game-state transition.

With one registered model, `--game` can be omitted. Otherwise choose its ID.
Player counts and defaults come from the model. The CLI creates IDs `p1`, `p2`,
etc.; the PHP API also accepts named participants, team IDs and controller labels.
The trainer requires three players and accepts `--hands=1` through `--hands=20`.
An unknown player, unsupported count or invalid model option is rejected.

Interactive actions can request text, integers, booleans, single choices and
multiple choices. Defaults, bounds and available choices come from the current
player view. For multiple choices enter comma-separated IDs. `/cancel` or end of
input during a prompt discards the pending action and leaves the session. When
no actions are available to this participant, the terminal returns; resume after
another participant or external event advances the game.

## Dealers and shuffling

Player-dealt games require each dealer to select a shuffle before their first
hand. Their choice is saved separately and can be confirmed with `keep-shuffle`
or changed with `shuffle --type=ID` on their next turn to deal. Built-ins are
`uniform`, `riffle`, `overhand` and `hindu`; trusted modules can register custom
strategies, including exact scripted orders.

The shared `Dealer` component records assignments, preferences, cuts and finished
deals. The game model controls replacement and whether cutting is required.
Durak normally has no cut and the previous loser deals; Preferans rotates all
seats and requires a cut. Holdem supports a player on the button or an automatic
dealer. Ochko uses its human banker; Blackjack uses the automatic house. See
[dealing policies and examples](docs/DEALING.md) for the exact options.

## Private session storage

**Checkpoint files contain all hidden game state and the private random-stream
key. Do not publish, share or expose them as player responses.** This application is a local, single-user tool. It does
not provide multiplayer authentication or protection against someone who can read
your files. `--as` chooses a perspective in a trusted local terminal; it does not
prove the operator owns that participant.

`CARDGAMES_STATE_DIR` selects a dedicated storage directory. The Docker wrapper
requires an absolute path and rejects a final symlink. Directories must have mode
`0700`; regular checkpoint and lock files must have mode `0600`. Existing unsafe
permissions are rejected, not silently changed. For example:

```bash
mkdir -m 700 "$HOME/cardgames-sessions"
export CARDGAMES_STATE_DIR="$HOME/cardgames-sessions"
bash scripts/play.sh new evening --game=trainer --as=p3
bash scripts/play.sh play evening --as=p3
```

Each session uses a persistent lock file, bounded JSON (at most 1 MiB), strict
module validation and an atomic replacement in the same directory. Updates reload
the current checkpoint while holding an exclusive lock. Failed actions leave the
previous checkpoint intact. Locks serialize cooperating local processes; they are
not a distributed locking mechanism. Atomic replacement does not guarantee
durability after a power failure.

Session checkpoints start at format **1**. They include model identity, ruleset
and catalog identifiers, state schema, setup, roster, revision and random-stream
state. These fields are validated against the registered model. The per-command
revision is a concurrency counter, independent of the checkpoint format number.

## Add a game

Register trusted `GameModule` objects in [config/games.php](config/games.php).
Shared code under `src/` contains no rules for a particular card game. Bundled
models live under `games/`; the trainer lives under `examples/Trainer/`. The
[module guide](docs/ADDING-A-GAME.md) covers the signatures and examples; the
[contract](docs/GAME-MODEL-CONTRACT.md) specifies ownership and limitations.

- `GameModule::definition()` describes identity, player constraints, options,
  readable rules and adapter capabilities. `validateSetup()` rejects combinations
  that individual fields cannot validate, before randomness is allocated.
- `Game::view(Viewer)` supplies only that viewer's information and available
  actions. `Game::act(GameCommand)` enforces the model's phase, actor and rules.
- `GameView` distinguishes active, waiting, paused, finished and aborted states.
  Scores use exact integer/fraction components at any stage: provisional turn
  scores, settled rounds, running totals and final adjustments. Models decide the
  formulas, timing, visibility, ranking and tie breaks. The host does not add score
  rows together or infer winners. Results can name teams, shared winners, losers,
  tied ranks and separate awards.
- `Session::act()` checks membership and revision, normalizes typed arguments and
  commits validated state plus randomness together. Failed actions discard their
  candidate state. `JsonSessionStore::update()` adds the file transaction.
- `GameServices` supplies an injectable clock and a checkpointed private random
  stream. `StreamShuffle` connects it to CardDeck for later shuffles as well as
  the initial deal. Restore is required to consume no randomness.

`ChipLedger` transfers a conserved supply of integer game units between explicit
accounts. `Dice` uses the supplied session stream. The
[composition guide](docs/COMPOSING-RESOURCES.md) describes using them together
and adapting external packages without bypassing session transactions.

CardDeck supports custom catalogs, repeated/mixed packs, custom shufflers and
in-game additions or transfers. Models own dealing order, zones, cross-deck
ownership checks and any effects or metadata. The conformance fixtures under
`tests/Fixtures/` exercise these combinations; they are tests, not bundled games.
The [custom-scoring example](docs/ADDING-A-GAME.md#custom-rules-and-intermediate-scoring)
proves separate turn, round and final calculations, accumulated totals and a
model-defined lowest-score winner through the same host.

The CLI handles sequential input and serialized private commitments. Models
requiring real-time input or automatic timers must declare capabilities this
adapter cannot satisfy. There is no scheduler, bot runner, network transport,
public replay log or tournament service. The registered participant roster is
fixed for one session; models may track active/eliminated roles within it.

## Persistent tables and independent services

`TableService` adds persistent seats, readiness, controller replacement, frozen
match rosters, separate hand consent and exact settlement. Holdem supports fixed
or individual contributions; practice and score-only play do not touch wallets.
After a terms change, the table offers readiness only for an admissible choice.
Hosts can supply a roster check for start previews and execution.
See [the table API and CLI](docs/TABLES.md), [worker ownership](docs/OCTANE.md),
the [local performance and shuffle results](docs/reports/PERFORMANCE.md) and
the [18 December cross-project report](docs/LOBBY-PLAYER-VERIFICATION.md).
The companion GamePlayer and GameLobby packages remain independent; their
PostgreSQL reference application contains the cross-package adapters.

Custom games can provide [timeout and cancellation rules](docs/LIFECYCLE-POLICIES.md),
including automatic actions, continued play and model-computed final settlement.

## Development and coverage

```bash
bash scripts/check.sh
bash scripts/coverage.sh
```

Both Compose commands default to a 900-second Composer process timeout.
The 200-hand Preferans regression can exceed Composer's usual 300 seconds.
On slower or shared machines set `COMPOSER_PROCESS_TIMEOUT=1800` before
either command. The full suite and code quality checks remain enabled.

The 19 December 2026 gate used PHP 8.5.11, PHPUnit 13.5.4, PCOV 1.0.12
and a process timeout of 1800 seconds.

| Check | Result |
| --- | --- |
| PHPUnit | 900 tests, 7849 assertions |
| Failures / errors / skipped | 0 / 0 / 0 |
| Backend rules | 301 PHP files, 0 violations |
| Line coverage | 96.05% (4933/5136), rounded from Clover |

Both commands run through Docker Compose without modifying the source tree or
installing host dependencies. Checks include platform and Composer validation,
PHP syntax, the backend rules and their mutation fixtures, PHPUnit and CLI
integration across separate processes. Tests cover actor-specific hidden views, typed prompts, team interrupts, private
commitments, pause and round boundaries, custom cards, transfers, exact fractions,
future shuffles, invalid saves, staged custom scoring, transactional rollback and concurrent stale
commands. Private-storage checks also exercise permissions and link rejection.
Bundled-game tests exercise complete matches, Durak transfer capacity, Preferans
auction/whist variants, 2/3/4-player tables, exact cut/deal/move scripts and zero-sum ledgers, poker hand evaluation and side pots,
blackjack insurance/splits/doubles/surrender, and shared cards/dice/chips rollback.

The rules require strict types, typed parameters/properties/returns, explicit
class imports, strict comparisons, PHP files of at most 300 lines, and functions,
methods and closures of at most 40 source lines (including tests). The
checker and its self-test are adapted from CardDeck's StrumOK backend checks.
The 40-line method limit is this project's readability budget, not a PSR-12 rule.
See the [rules and test audit](docs/QUALITY-AUDIT.md) for coverage boundaries and
known profile limitations.

Coverage output is written to `coverage/run-*/`: open `html/index.html`, or use
`summary.txt`, `clover.xml` and `junit.xml`. GitHub Actions publishes the same files
as the `cardgames-coverage` artifact and writes measured results to the run summary.
PCOV reports line coverage; branch coverage is not measured.

Composer installs the revision in `composer.lock`, including CardDeck. The VCS
repository entry allows installation before a tagged Packagist release. Updating
dependencies is an explicit maintenance operation; `composer install` does not
follow CardDeck's latest `main` automatically.

## Long-lived workers

Session state and random streams are isolated. Stateful game operations use
instance services; pure calculators may remain static. Custom model factories
create session-owned modules. See [worker safety and Octane integration](docs/WORKER-SAFETY.md)
for lifetime contracts, concurrency tests and persistence limits.

Contributor budgets and mandatory checks are in [AGENTS.md](AGENTS.md).

## License

[MIT](LICENSE).
