#!/usr/bin/env bash
set -euo pipefail

cd -- "$(dirname -- "$0")/.."
state=$(mktemp -d)
trap 'rm -rf -- "$state"' EXIT
export CARDGAMES_STATE_DIR=$state
php bin/cardgames.php info trainer >"$state/info.out"
php bin/cardgames.php new smoke --game=trainer --hands=2 --as=p2 >"$state/new.out"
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
if php bin/cardgames.php new smoke --game=trainer >"$state/duplicate.out" 2>&1; then
    echo 'Duplicate sessions must not overwrite existing progress.' >&2
    exit 1
fi
cmp "$state/before.json" "$state/smoke.json"
for model in durak durak-transfer preferans-sochi preferans-leningrad holdem ochko blackjack; do
    php bin/cardgames.php info "$model" >"$state/$model-info.out"
    php bin/cardgames.php new "model-$model" --game="$model" --hands=1 >"$state/$model-new.out"
    php bin/cardgames.php show "model-$model" --as=p1 >"$state/$model-view.out"
done
for model in durak durak-transfer; do
    php bin/cardgames.php act "model-$model" shuffle --as=p2 --revision=0 --type=uniform >"$state/$model-shuffle.out"
    php bin/cardgames.php act "model-$model" deal --as=p2 --revision=1 >"$state/$model-deal.out"
done
php bin/cardgames.php act model-holdem shuffle --as=p1 --revision=0 --type=riffle >"$state/poker-shuffle.out"
php bin/cardgames.php act model-holdem cut --as=p2 --revision=1 --count=4 >"$state/poker-cut.out"
php bin/cardgames.php act model-holdem deal --as=p1 --revision=2 >"$state/poker-deal.out"
php bin/cardgames.php act model-holdem fold --as=p1 --revision=3 >"$state/poker-finish.out"
php bin/cardgames.php act model-ochko shuffle --as=p1 --revision=0 --type=overhand >"$state/ochko-shuffle.out"
php bin/cardgames.php act model-ochko cut --as=p2 --revision=1 --count=1 >"$state/ochko-cut.out"
php bin/cardgames.php act model-ochko deal --as=p1 --revision=2 >"$state/ochko-deal.out"
php bin/cardgames.php act model-ochko bet --as=p2 --revision=3 --amount=1 >"$state/ochko-bet.out"
php bin/cardgames.php act model-blackjack cut --as=p1 --revision=0 --count=1 >"$state/blackjack-cut.out"
php bin/cardgames.php act model-blackjack bet --as=p1 --revision=1 --amount=1 >"$state/blackjack-bet.out"
php bin/cardgames.php new house-poker --game=holdem --dealer=house --shuffle=hindu --hands=1 >"$state/house-poker-new.out"
php bin/cardgames.php act house-poker cut --as=p2 --revision=0 --count=4 >"$state/house-poker-cut.out"
php bin/cardgames.php act house-poker fold --as=p1 --revision=1 >"$state/house-poker-finish.out"
for model in preferans-sochi preferans-leningrad; do
    php bin/cardgames.php act "model-$model" shuffle --as=p3 --revision=0 --type=uniform >"$state/$model-shuffle.out"
    php bin/cardgames.php act "model-$model" cut --as=p2 --revision=1 --count=4 >"$state/$model-cut.out"
    php bin/cardgames.php act "model-$model" deal --as=p3 --revision=2 >"$state/$model-deal.out"
    php bin/cardgames.php act "model-$model" pass --as=p1 --revision=3 >"$state/$model-first.out"
    php bin/cardgames.php act "model-$model" pass --as=p2 --revision=4 >"$state/$model-second.out"
    php bin/cardgames.php act "model-$model" pass --as=p3 --revision=5 >"$state/$model-raspasy.out"
done
for players in 2 4; do
    name="preferans-$players"
    php bin/cardgames.php new "$name" --game=preferans-sochi --players="$players" --hands=1 >"$state/$name-new.out"
    php bin/cardgames.php act "$name" shuffle --as="p$players" --revision=0 --type=uniform >"$state/$name-shuffle.out"
    php bin/cardgames.php act "$name" cut --as="p$((players - 1))" --revision=1 --count=28 >"$state/$name-cut.out"
    php bin/cardgames.php act "$name" deal --as="p$players" --revision=2 >"$state/$name-deal.out"
    php bin/cardgames.php act "$name" pass --as=p1 --revision=3 >"$state/$name-pass.out"
    php bin/cardgames.php act "$name" pass --as=p2 --revision=4 >"$state/$name-pass.out"
    if [[ $players == 4 ]]; then
        php bin/cardgames.php act "$name" pass --as=p3 --revision=5 >"$state/$name-pass.out"
    fi
    php bin/cardgames.php show "$name" --as=p1 >"$state/$name-raspasy.out"
done
php -r '
$directory = getenv("CARDGAMES_STATE_DIR");
if (!str_contains(file_get_contents($directory . "/poker-finish.out"), "Status: finished")) { exit(1); }
foreach (["preferans-sochi", "preferans-leningrad", "preferans-2", "preferans-4"] as $model) {
    if (!str_contains(file_get_contents($directory . "/" . $model . "-raspasy.out"), "Contract: raspasy")) { exit(1); }
}
foreach (glob($directory . "/*-view.out") as $path) {
    if (str_contains(file_get_contents($path), "physical_ids")) { exit(1); }
}
'
echo 'Bundled games CLI integration passed: discovery, setup, persistence, player/house dealers, optional cuts, betting and 2/3/4-player Preferans auctions.'
echo 'CLI integration passed: actor views, detach, pause/resume, later shuffle, completion and duplicate protection.'
