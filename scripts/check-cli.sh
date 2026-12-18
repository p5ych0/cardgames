#!/usr/bin/env bash
set -euo pipefail

cd -- "$(dirname -- "$0")/.."
state=$(mktemp -d)
trap 'rm -rf -- "$state"' EXIT
export CARDGAMES_STATE_DIR=$state
php bin/cardgames.php info trainer >"$state/info.out"
php bin/cardgames.php new smoke --hands=2 --as=p2 >"$state/new.out"
printf 'wrong\n1\nq\n' | php bin/cardgames.php play smoke --as=p2 >"$state/play.out"
php bin/cardgames.php show smoke >"$state/public.out"
php bin/cardgames.php show smoke --as=p2 >"$state/resume.out"
php bin/cardgames.php act smoke pause --as=p1 --revision=1 >"$state/pause.out"
php bin/cardgames.php act smoke resume --as=p3 --revision=2 >"$state/unpause.out"
php bin/cardgames.php act smoke finish --as=p2 --revision=3 >"$state/boundary.out"
php bin/cardgames.php act smoke next --as=p1 --revision=4 >"$state/next.out"
php bin/cardgames.php act smoke finish --as=p3 --revision=5 >"$state/finish.out"
php bin/cardgames.php play smoke --as=p1 </dev/null >"$state/complete.out"
php -r '
foreach (["info" => "Players: 3..3", "new" => "Seat: 2 of 3", "play" => "Unknown action", "resume" => "Round: 1/5",
    "pause" => "Status: paused", "boundary" => "Status: waiting", "next" => "Hand: 2/2",
    "finish" => "Hands: 10 / 10 / 10", "complete" => "Session complete."] as $file => $expected) {
    $output = file_get_contents(getenv("CARDGAMES_STATE_DIR") . "/" . $file . ".out");
    if (!str_contains($output, $expected) || str_contains($output, "physical_ids")) { exit(1); }
}
if (str_contains(file_get_contents(getenv("CARDGAMES_STATE_DIR") . "/public.out"), "Your hand:")) { exit(1); }
'
cp "$state/smoke.json" "$state/before.json"
if php bin/cardgames.php act smoke finish --as=p3 --revision=5 >"$state/retry.out" 2>&1; then
    echo 'A repeated command must not apply twice.' >&2
    exit 1
fi
if php bin/cardgames.php new smoke >"$state/duplicate.out" 2>&1; then
    echo 'Duplicate sessions must not overwrite existing progress.' >&2
    exit 1
fi
cmp "$state/before.json" "$state/smoke.json"
echo 'CLI integration passed: actor views, detach, pause/resume, later shuffle, completion and duplicate protection.'
