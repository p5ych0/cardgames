<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Storage;

use RuntimeException;

/** Publish a private inode without changing the worker's process-wide umask. */
final class PrivateLock
{
    /** @return resource|null A newly published, exclusively locked file, or an existing path. */
    public static function create(string $path): mixed
    {
        if (file_exists($path) || is_link($path)) {
            return null;
        }
        $temporary = tempnam(dirname($path), '.new-lock-');
        if ($temporary === false) {
            throw new RuntimeException('Cannot create a private lock.');
        }
        $handle = null;
        $published = false;
        try {
            if (dirname($temporary) !== dirname($path) || !chmod($temporary, 0600)) {
                throw new RuntimeException('Cannot protect a private lock.');
            }
            $handle = fopen($temporary, 'r+b');
            if ($handle === false || !flock($handle, LOCK_EX | LOCK_NB)) {
                throw new RuntimeException('Cannot initialize a private lock.');
            }
            $published = @link($temporary, $path);
            if (!$published && !file_exists($path) && !is_link($path)) {
                throw new RuntimeException('Cannot publish a private lock.');
            }

            return $published ? $handle : null;
        } finally {
            unlink($temporary);
            if (!$published && is_resource($handle)) {
                fclose($handle);
            }
        }
    }
}
