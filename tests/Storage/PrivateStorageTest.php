<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Storage;

use InvalidArgumentException;
use P5ych0\CardGames\Storage\JsonSessionStore;
use P5ych0\CardGames\Tests\Support\FilesystemTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class PrivateStorageTest extends FilesystemTestCase
{
    #[DataProvider('invalidDirectories')]
    public function testInvalidStorageLocationIsRejected(string $path): void
    {
        $this->expectException(InvalidArgumentException::class);
        new JsonSessionStore($path, $this->registry);
    }

    public static function invalidDirectories(): array
    {
        return [[''], ['/'], ["bad\0path"], ['php://memory']];
    }

    public function testPublicDirectoryIsNotSilentlyRepaired(): void
    {
        chmod($this->directory, 0755);
        try {
            new JsonSessionStore($this->directory, $this->registry);
            self::fail('Public directory accepted.');
        } catch (InvalidArgumentException) {
            clearstatcache(true, $this->directory);
            self::assertSame(0755, fileperms($this->directory) & 0777);
        } finally {
            chmod($this->directory, 0700);
        }
    }

    public function testSymlinkDirectoryIsRejected(): void
    {
        mkdir($this->directory . '/real', 0700);
        symlink($this->directory . '/real', $this->directory . '/alias');
        $this->expectException(InvalidArgumentException::class);
        new JsonSessionStore($this->directory . '/alias', $this->registry);
    }

    #[DataProvider('unsafeFiles')]
    public function testUnsafeCheckpointAndLockFilesAreRejected(string $filename, string $kind): void
    {
        $this->store->create('saved', $this->registry->start('trainer'));
        $path = $this->directory . '/' . $filename;
        if ($kind === 'permissions') {
            chmod($path, 0644);
        } elseif ($kind === 'hardlink') {
            link($path, $this->directory . '/linked');
        } else {
            rename($path, $this->directory . '/original');
            symlink($this->directory . '/original', $path);
        }
        $this->expectException(InvalidArgumentException::class);
        $this->store->load('saved');
    }

    public static function unsafeFiles(): array
    {
        return [['saved.json', 'permissions'], ['saved.json', 'hardlink'], ['saved.json', 'symlink'],
            ['.saved.lock', 'permissions'], ['.saved.lock', 'hardlink'], ['.saved.lock', 'symlink']];
    }

    public function testDirectoryBecomingPublicStopsUpdates(): void
    {
        $this->store->create('saved', $this->registry->start('trainer'));
        chmod($this->directory, 0755);
        $this->expectException(InvalidArgumentException::class);
        try {
            $this->store->load('saved');
        } finally {
            chmod($this->directory, 0700);
        }
    }
}
