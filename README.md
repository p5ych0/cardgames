# CardGames

[![CI](https://github.com/p5ych0/cardgames/actions/workflows/ci.yml/badge.svg)](https://github.com/p5ych0/cardgames/actions/workflows/ci.yml)
[![PHP](https://img.shields.io/badge/PHP-8.5%2B-777BB4)](composer.json)
[![License: MIT](https://img.shields.io/badge/License-MIT-blue.svg)](LICENSE)

A terminal host for supplied game models, powered by
[CardDeck](https://github.com/p5ych0/carddeck). Models own the rules; the host
provides command routing, rendering and persistence. A bundled example model is
an interactive deal trainer: 32 cards, three hands of ten and a two-card talon.

Create a session, deal round by round, inspect your own hand, quit and resume in a
later process. Every successful action is saved automatically. Other players'
cards, the talon contents and the remaining order are hidden from the terminal view.

This is a starter application. The trainer demonstrates dealing and persistence;
it does not implement bidding, tricks, opponents, scoring or a complete card game.

The [game model contract and gap assessment](docs/GAME-MODEL-CONTRACT.md) separates
implemented hooks from the player, lifecycle, scoring and input contracts still
needed. The [survey of card game families](docs/CARD-GAME-SURVEY.md) explains those
requirements using published rules. This host does not yet support every surveyed
mechanic or real-time play.

## Requirements

The recommended workflow uses Docker Engine and Docker Compose v2 on Linux, plus
Bash. Host PHP and Composer are not required. Commands use an isolated Compose
project, a read-only source mount and your non-root UID/GID.

For native execution, install:

- PHP 8.5 or later within the Composer constraint, with `ext-ds ^2.0`, `ext-json`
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
bash scripts/play.sh new practice --game=trainer --seat=2
bash scripts/play.sh play practice
```

In the trainer, enter `1` or `deal` to deal two cards to each player. Enter `2` or
`finish` to deal the remaining rounds. Enter `q` or `quit` to leave. End of input
also exits cleanly. The two-card talon is reserved before the first round.

Resume with the same `play` command, or perform individual actions:

```bash
bash scripts/play.sh show practice
bash scripts/play.sh act practice deal
bash scripts/play.sh act practice finish
```

Each command runs in a disposable container. The wrapper installs the locked
production dependencies inside that container, so an uncached invocation needs
network access. Session files stay in the host's ignored `.state/` directory.
Use another name to start a fresh deal; creating an existing name never overwrites
its progress.

For native execution:

```bash
composer install --no-dev
php bin/cardgames.php new practice --seat=1
php bin/cardgames.php play practice
```

## Commands

| Command | Purpose |
| --- | --- |
| `help` | Print usage; also the default when no command is supplied |
| `list` | List registered game modules |
| `new NAME --game=ID --key=value` | Create a session; the selected model validates its setup options |
| `show NAME` | Show only the module's public player view |
| `act NAME ACTION --key=value` | Validate, apply and save a module action |
| `play NAME` | Run the interactive menu until quit or completion |

Session names contain 1-64 ASCII letters, digits, underscores or hyphens and start
with a letter or digit. Options use unique `--name=value` arguments. Exit codes
are `0` for success, `2` for invalid input or checkpoint format, and `1` for an
operational failure or rejected game-state transition.

With exactly one registered model, `--game` can be omitted. Otherwise choose its
ID explicitly. The bundled trainer accepts `--seat=1`, `--seat=2` or `--seat=3`
and defaults to seat 1; these are trainer rules, not shared host options.

The interactive menu currently supports actions without parameters. A module can
expose parameterized actions through `act`; richer prompts can be added when a
specific game needs them.

## Private session storage

**Checkpoint files contain the entire hidden deal. Do not publish, share or expose
them as player responses.** This application is a local, single-user tool. It does
not provide multiplayer authentication or protection against someone who can read
your files.

`CARDGAMES_STATE_DIR` selects a dedicated storage directory. The Docker wrapper
requires an absolute path and rejects a final symlink. Directories must have mode
`0700`; regular checkpoint and lock files must have mode `0600`. Existing unsafe
permissions are rejected, not silently changed. For example:

```bash
mkdir -m 700 "$HOME/cardgames-sessions"
export CARDGAMES_STATE_DIR="$HOME/cardgames-sessions"
bash scripts/play.sh new evening --seat=3
bash scripts/play.sh play evening
```

Each session uses a persistent lock file, bounded JSON (at most 1 MiB), strict
module validation and an atomic replacement in the same directory. Updates reload
the current checkpoint while holding an exclusive lock. Failed actions leave the
previous checkpoint intact. Locks serialize cooperating local processes; they are
not a distributed locking mechanism. Atomic replacement does not guarantee
durability after a power failure.

## Add a game

Game rules belong to models, which can live in separate Composer packages.
CardDeck remains a separate dependency. Register trusted model objects in
[config/games.php](config/games.php). See [the module guide](docs/ADDING-A-GAME.md)
for the current extension points, and the [model contract](docs/GAME-MODEL-CONTRACT.md)
for the required next stage.

- [Game::act()](src/Game/Game.php) validates actions and updates game state;
  `Game::view()` returns only player-visible information.
- [GameModule::start()](src/Game/GameModule.php) and `GameModule::restore()` create
  and validate module state.
- [GameRegistry](src/Game/GameRegistry.php) allows only explicitly registered
  modules. Registration does not require editing the console or session host.
- [Session::snapshot()](src/Game/Session.php) wraps the module state in a versioned
  envelope. [JsonSessionStore::update()](src/Storage/JsonSessionStore.php) persists
  all changes to that session together.

The trainer is an example under `examples/Trainer/`; shared code is under `src/`.
New models can use custom cards, repeated packs, different shufflers and in-game
additions or transfers through CardDeck's public API. Models must implement the
corresponding rules and validate them; library capability alone is not game support.

## Development and coverage

```bash
bash scripts/check.sh
bash scripts/coverage.sh
```

Validated with PHP 8.5.11, PHPUnit 13.5.4 and PCOV 1.0.12:

| Check | Result |
| --- | --- |
| PHPUnit | 118 tests, 327 assertions |
| Failures / errors / skipped | 0 / 0 / 0 |
| Backend rules | 29 PHP files, 0 violations |
| Line coverage | 92.37% (230/249) |

Both commands run through Docker Compose without modifying the source tree or
installing host dependencies. Checks include platform and Composer validation,
PHP syntax, the backend rules and their mutation fixtures, PHPUnit and CLI
integration across separate processes. Tests cover hidden-card views, exact
resume, invalid actions, private storage and concurrent writers.

The rules require strict types, typed parameters/properties/returns, explicit
class imports, strict comparisons and PHP files of at most 300 lines. The
checker and its self-test are adapted from CardDeck's StrumOK backend checks.

Coverage output is written to `coverage/run-*/`: open `html/index.html`, or use
`summary.txt`, `clover.xml` and `junit.xml`. GitHub Actions publishes the same files
as the `cardgames-coverage` artifact and writes measured results to the run summary.
PCOV reports line coverage; branch coverage is not measured.

Composer installs the revision in `composer.lock`, including CardDeck. The VCS
repository entry allows installation before a tagged Packagist release. Updating
dependencies is an explicit maintenance operation; `composer install` does not
follow CardDeck's latest `main` automatically.

## License

[MIT](LICENSE).
