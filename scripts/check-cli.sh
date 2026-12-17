#!/usr/bin/env bash
set -euo pipefail

cd -- "$(dirname -- "$0")/.."
state=$(mktemp -d)
trap 'rm -rf -- "$state"' EXIT
export CARDGAMES_STATE_DIR=$state
php bin/cardgames.php new smoke --seat=2 >"$state/new.out"
printf 'wrong\n1\nq\n' | php bin/cardgames.php play smoke >"$state/play.out"
php bin/cardgames.php show smoke >"$state/resume.out"
php bin/cardgames.php act smoke finish >"$state/finish.out"
php bin/cardgames.php play smoke </dev/null >"$state/complete.out"
php -r '
foreach (["new" => "Seat: 2 of 3", "play" => "Unknown action", "resume" => "Round: 1/5",
    "finish" => "Hands: 10 / 10 / 10", "complete" => "Session complete."] as $file => $expected) {
    $output = file_get_contents(getenv("CARDGAMES_STATE_DIR") . "/" . $file . ".out");
    if (!str_contains($output, $expected) || str_contains($output, "physical_ids")) { exit(1); }
}
'
if php bin/cardgames.php new smoke >"$state/duplicate.out" 2>&1; then
    echo 'Duplicate sessions must not overwrite existing progress.' >&2
    exit 1
fi
echo 'CLI integration passed: separate processes, interactive input, resume, completion and duplicate protection.'
