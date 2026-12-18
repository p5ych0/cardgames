<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Support;

use P5ych0\CardGames\Game\GameRegistry;
use P5ych0\CardGames\Examples\Trainer\TrainerModule;
use P5ych0\CardGames\Storage\JsonSessionStore;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

abstract class FilesystemTestCase extends TestCase
{
    protected string $directory;
    protected GameRegistry $registry;
    protected JsonSessionStore $store;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/cardgames-tests-' . bin2hex(random_bytes(8));
        $this->registry = new GameRegistry([new TrainerModule()]);
        $this->store = new JsonSessionStore($this->directory, $this->registry);
    }

    protected function tearDown(): void
    {
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->directory, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($files as $file) {
            if ($file->isDir() && !$file->isLink()) {
                rmdir($file->getPathname());
            } else {
                unlink($file->getPathname());
            }
        }
        rmdir($this->directory);
    }
}
