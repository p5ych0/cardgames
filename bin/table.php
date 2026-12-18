<?php

declare(strict_types=1);

namespace P5ych0\CardGames;

use P5ych0\CardGames\Console\TableApplication;
use P5ych0\CardGames\Table\FileTableStore;
use P5ych0\CardGames\Table\TableCodec;
use P5ych0\CardGames\Table\TableRules;
use P5ych0\CardGames\Table\TableService;
use Throwable;

require dirname(__DIR__) . '/vendor/autoload.php';

try {
    $rules = new TableRules(require dirname(__DIR__) . '/config/tables.php');
    $directory = getenv('CARDGAMES_TABLE_DIR');
    $store = new FileTableStore($directory === false ? dirname(__DIR__) . '/.tables' : $directory, new TableCodec($rules));
    $application = new TableApplication(new TableService($store, $rules));
    $result = $application->run(array_slice($argv, 1));
    fwrite(STDOUT, json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n");
} catch (Throwable $error) {
    fwrite(STDERR, 'Table command rejected: ' . $error->getMessage() . "\n");
    exit(1);
}
