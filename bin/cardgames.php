<?php

declare(strict_types=1);

namespace P5ych0\CardGames;

use P5ych0\CardGames\Console\ConsoleApplication;
use P5ych0\CardGames\Game\GameRegistry;
use P5ych0\CardGames\Storage\JsonSessionStore;
use RuntimeException;
use Throwable;

require dirname(__DIR__) . '/vendor/autoload.php';

try {
    $registry = require dirname(__DIR__) . '/config/games.php';
    if (!$registry instanceof GameRegistry) {
        throw new RuntimeException('Game configuration must return a registry of trusted models.');
    }
    $directory = getenv('CARDGAMES_STATE_DIR');
    $store = new JsonSessionStore($directory === false ? dirname(__DIR__) . '/.state' : $directory, $registry);
    $application = new ConsoleApplication($registry, $store);
    exit($application->run(
        array_slice($argv, 1),
        static function (): ?string {
            $line = fgets(STDIN);

            return $line === false ? null : $line;
        },
        static function (string $text): void { fwrite(STDOUT, $text); },
        static function (string $text): void { fwrite(STDERR, $text); },
    ));
} catch (Throwable) {
    fwrite(STDERR, "Cannot start CardGames. Check game registration and private storage permissions (0700).\n");
    exit(1);
}
