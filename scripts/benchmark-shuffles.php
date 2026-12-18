<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tools;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/ShuffleBenchmark.php';

echo json_encode((new ShuffleBenchmark())->run(), JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT), "\n";
