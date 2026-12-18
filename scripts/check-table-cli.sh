#!/usr/bin/env bash
set -euo pipefail

cd -- "$(dirname -- "$0")/.."
table_state=$(mktemp -d)
trap 'rm -rf -- "$table_state"' EXIT
export CARDGAMES_TABLE_DIR=$table_state
php bin/table.php create demo --as=owner --profile=holdem --players=2,3,4,5,6 --mode=practice --buy-in=600 \
    '--options={"dealer":"house","cut":false,"hands":1}' >"$table_state/create.out"
php bin/table.php list --free=true >"$table_state/list.out"
php bin/table.php join demo --as=123 --revision=0 '--arguments={"seat":2,"invite":null}' >"$table_state/join1.out"
php bin/table.php join demo --as=bob --revision=1 '--arguments={"seat":5,"invite":null}' >"$table_state/join2.out"
php bin/table.php ready demo --as=123 --revision=2 >"$table_state/ready1.out"
php bin/table.php ready demo --as=bob --revision=3 >"$table_state/ready2.out"
php bin/table.php start demo --as=owner --revision=4 >"$table_state/start.out"
php bin/table.php show demo --as=123 >"$table_state/personal.out"
php bin/table.php show demo >"$table_state/public.out"
table_action=$(php -r '
$view = json_decode(file_get_contents(getenv("CARDGAMES_TABLE_DIR") . "/start.out"), true, 64, JSON_THROW_ON_ERROR);
echo json_encode(["session_id" => $view["session_id"], "session_revision" => 0, "action" => "fold", "arguments" => []], JSON_THROW_ON_ERROR);
')
php bin/table.php act demo --as=123 --revision=5 "--arguments=$table_action" >"$table_state/fold.out"
if php bin/table.php act demo --as=123 --revision=5 "--arguments=$table_action" >"$table_state/stale.out" 2>&1; then
    echo 'A stale table command was accepted.' >&2
    exit 1
fi
php bin/table.php settle demo --revision=6 >"$table_state/settled.out"
php bin/table.php close demo --as=owner --revision=7 >"$table_state/closed.out"
php -r '
$root = getenv("CARDGAMES_TABLE_DIR");
$read = static fn (string $name): array => json_decode(file_get_contents($root . "/" . $name . ".out"), true, 64, JSON_THROW_ON_ERROR);
if ($read("public")["game"]["structured"]["own_cards"] !== []) { exit(1); }
if (count($read("personal")["game"]["structured"]["own_cards"]) !== 2) { exit(1); }
if ($read("fold")["status"] !== "settling" || $read("settled")["seats"] !== []) { exit(1); }
if ($read("closed")["status"] !== "closed" || count($read("closed")["history"]) !== 1) { exit(1); }
'
echo 'Table CLI integration passed: sparse seats, private views, persistence, start, fold, settlement and stale command rejection.'
