<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tools;

use P5ych0\CardGames\Tests\Games\Preferans\PreferansScenario;
use P5ych0\CardGames\Tests\Support\LongMatch;
use P5ych0\CardGames\Tests\Support\HistoryBenchmark;
use P5ych0\CardGames\Tests\Support\LongMatchVerification;
use P5ych0\CardGames\Storage\JsonSessionStore;
use RuntimeException;

require dirname(__DIR__) . '/vendor/autoload.php';

$directory = $argv[1] ?? sys_get_temp_dir() . '/cardgames-history-' . bin2hex(random_bytes(8));
if (isset($argv[1])) {
    $registry = PreferansScenario::registry();
    $store = new JsonSessionStore($directory, $registry);
    $final = $store->load('long');
    $score = (new LongMatchVerification())->verify($final);
    $json = json_encode($final->snapshot(), JSON_THROW_ON_ERROR);
    foreach (['p1', 'p2', 'p3'] as $id) {
        $json = str_replace($id, $id . str_repeat('a', 62), $json);
    }
    $longIds = $registry->restore(json_decode($json, true, flags: JSON_THROW_ON_ERROR));
    $case = 'long-ids-' . bin2hex(random_bytes(4));
    $store->create($case, $longIds);
    if ($longIds->snapshot() !== $store->load($case)->snapshot()) {
        throw new RuntimeException('Long identifiers changed after persistence.');
    }
    $samples = json_decode(file_get_contents($directory . '/samples.json'), true, flags: JSON_THROW_ON_ERROR);
    $metrics = (new HistoryBenchmark(PreferansScenario::registry(), $directory))->measure($samples);
    echo json_encode(['final_score' => $score, 'long_ids_bytes' => strlen($json), ...$metrics], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT), "\n";
    exit(0);
}
$scenario = new LongMatch(PreferansScenario::registry(), $directory);
$result = $scenario->run();
file_put_contents($directory . '/samples.json', json_encode($scenario->samples(), JSON_THROW_ON_ERROR));
chmod($directory . '/samples.json', 0600);
echo json_encode(['private_directory' => $directory, ...$result], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT), "\n";
