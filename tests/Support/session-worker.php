<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Workers;

use DomainException;
use P5ych0\CardGames\Game\GameCommand;
use P5ych0\CardGames\Game\GameRegistry;
use P5ych0\CardGames\Game\Session;
use P5ych0\CardGames\Storage\JsonSessionStore;
use P5ych0\CardGames\Tests\Support\CounterModule;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$registry = new GameRegistry([new CounterModule()]);
$store = new JsonSessionStore($argv[1], $registry, waitForLock: true);
try {
    if ($argv[2] === 'create') {
        $store->create('counter', $registry->start('counter'));
    } elseif ($argv[2] === 'stale') {
        $store->update('counter', static function (Session $session): void {
            usleep(10000);
            $session->act(new GameCommand('p1', 'add', 0));
        });
    } else {
        for ($iteration = 0; $iteration < 3; ++$iteration) {
            $store->update('counter', static function (Session $session): void {
                usleep(10000);
                $session->act(new GameCommand('p1', 'add', $session->revision()));
            });
        }
    }
} catch (DomainException) {
    exit(3);
}
