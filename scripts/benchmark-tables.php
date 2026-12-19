<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tools;

use P5ych0\CardGames\Table\FileTableStore;
use P5ych0\CardGames\Table\FundingTerms;
use P5ych0\CardGames\Table\Table;
use P5ych0\CardGames\Table\TableActor;
use P5ych0\CardGames\Table\TableCodec;
use P5ych0\CardGames\Table\TableConfig;
use P5ych0\CardGames\Table\TableMode;
use P5ych0\CardGames\Table\TableRules;
use P5ych0\CardGames\Table\TableService;
use RuntimeException;

require dirname(__DIR__) . '/vendor/autoload.php';

function measureCatalogue(int $count): array
{
    $directory = sys_get_temp_dir() . '/cardgames-list-' . bin2hex(random_bytes(16));
    $rules = new TableRules(require dirname(__DIR__) . '/config/tables.php');
    $store = new FileTableStore($directory, new TableCodec($rules));
    $config = $rules->normalize(new TableConfig('trainer', [3], new FundingTerms(TableMode::ScoreOnly)));
    try {
        $store->run(static function () use ($store, $config, $count): void {
            for ($i = 0; $i < $count; ++$i) {
                $store->insert(new Table('table-' . $i, 'organizer', $config));
            }
        });
        $actor = TableActor::authenticated('viewer', 'controller', 'Viewer');
        $service = new TableService($store, $rules);
        $expected = $store->ids();
        $samples = [];
        for ($i = 0; $i < 5; ++$i) {
            $start = hrtime(true);
            $views = $service->list($actor);
            $samples[] = (hrtime(true) - $start) / 1000000;
            if (count($views) !== $count || array_column($views, 'id') !== $expected) {
                throw new RuntimeException('Listing changed table count or order.');
            }
        }
        sort($samples);

        return ['tables' => $count, 'samples_ms' => $samples, 'median_ms' => $samples[2]];
    } finally {
        foreach (scandir($directory) as $file) {
            if (!in_array($file, ['.', '..'], true)) {
                unlink($directory . '/' . $file);
            }
        }
        rmdir($directory);
    }
}

echo json_encode([measureCatalogue(100), measureCatalogue(1000)], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT), "\n";
