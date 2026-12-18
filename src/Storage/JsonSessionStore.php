<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Storage;

use DomainException;
use InvalidArgumentException;
use JsonException;
use OutOfBoundsException;
use P5ych0\CardGames\Game\GameRegistry;
use P5ych0\CardGames\Game\Session;
use RuntimeException;

final class JsonSessionStore implements SessionStore
{
    private const int MAX_BYTES = 1048576;
    private readonly string $directory;

    public function __construct(string $directory, private readonly GameRegistry $registry, private readonly bool $waitForLock = false)
    {
        $directory = rtrim($directory, '/');
        if ($directory === '' || str_contains($directory, "\0") || str_contains($directory, '://')) {
            throw new InvalidArgumentException('A private storage directory is required.');
        }
        if (!file_exists($directory) && !is_link($directory) && !@mkdir($directory, 0700, true)
            && !is_dir($directory)
        ) {
            throw new RuntimeException('Cannot create the storage directory.');
        }
        self::requirePrivatePath($directory, true);
        $resolved = realpath($directory);
        if ($resolved === false) {
            throw new RuntimeException('Cannot resolve the storage directory.');
        }
        $this->directory = $resolved;
    }

    public function create(string $name, Session $session): void
    {
        $this->locked($name, function (string $path) use ($session): void {
            if (file_exists($path) || is_link($path)) {
                throw new DomainException('A session with this name already exists.');
            }
            $this->write($path, $session, true);
        });
    }

    public function load(string $name): Session
    {
        return $this->locked($name, fn (string $path): Session => $this->read($path), LOCK_SH);
    }

    /** @param callable(Session): void $operation */
    public function update(string $name, callable $operation): Session
    {
        return $this->locked($name, function (string $path) use ($operation): Session {
            $session = $this->read($path);
            $operation($session);
            $this->write($path, $session, false);

            return $session;
        });
    }

    private function locked(string $name, callable $operation, int $mode = LOCK_EX): mixed
    {
        if (preg_match('/\A[A-Za-z0-9][A-Za-z0-9_-]{0,63}\z/', $name) !== 1) {
            throw new InvalidArgumentException('Use a session name of 1 to 64 letters, digits, underscores or hyphens.');
        }
        self::requirePrivatePath($this->directory, true);
        $path = $this->directory . '/' . $name . '.json';
        $lockPath = $this->directory . '/.' . $name . '.lock';
        $lock = PrivateLock::create($lockPath);
        if ($lock === null) {
            self::requirePrivatePath($lockPath, allowLinked: true);
            $lock = @fopen($lockPath, 'r+b');
        }
        if ($lock === false) {
            throw new RuntimeException('Cannot open the checkpoint lock.');
        }
        try {
            if (!@flock($lock, $mode | ($this->waitForLock ? 0 : LOCK_NB))) {
                throw new CheckpointBusy('The checkpoint is busy. Retry the complete transaction later.');
            }
            self::requireSameFile($lockPath, $lock);

            return $operation($path);
        } finally {
            // Keep the lock file: unlinking it can let waiters lock different inodes.
            fclose($lock);
        }
    }

    private function read(string $path): Session
    {
        if (!file_exists($path) && !is_link($path)) {
            throw new OutOfBoundsException('The checkpoint does not exist.');
        }
        self::requirePrivatePath($path);
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException('Cannot read the checkpoint.');
        }
        try {
            self::requireSameFile($path, $handle);
            $json = @stream_get_contents($handle, self::MAX_BYTES + 1);
        } finally {
            fclose($handle);
        }
        if ($json === false) {
            throw new RuntimeException('Cannot read the checkpoint.');
        }
        if (strlen($json) > self::MAX_BYTES) {
            throw new InvalidArgumentException('The checkpoint exceeds the size limit.');
        }
        try {
            $checkpoint = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException $error) {
            throw new InvalidArgumentException('The checkpoint contains invalid JSON.', previous: $error);
        }
        if (!is_array($checkpoint)) {
            throw new InvalidArgumentException('The checkpoint must contain an object.');
        }

        return $this->registry->restore($checkpoint);
    }

    private function write(string $path, Session $session, bool $create): void
    {
        $json = json_encode($session->snapshot(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT, 64) . "\n";
        if (strlen($json) > self::MAX_BYTES) {
            throw new InvalidArgumentException('The checkpoint exceeds the size limit.');
        }
        $temporary = @tempnam($this->directory, '.checkpoint-');
        if ($temporary === false) {
            throw new RuntimeException('Cannot create a temporary checkpoint.');
        }
        try {
            if (dirname($temporary) !== $this->directory || !@chmod($temporary, 0600)) {
                throw new RuntimeException('Cannot protect the temporary checkpoint.');
            }
            if (@file_put_contents($temporary, $json) !== strlen($json)) {
                throw new RuntimeException('Cannot write the complete checkpoint.');
            }
            if ($create) {
                clearstatcache(true, $path);
                if (file_exists($path) || is_link($path)) {
                    throw new DomainException('A session with this name already exists.');
                }
            } else {
                self::requirePrivatePath($path);
            }
            if (!@rename($temporary, $path)) {
                throw new RuntimeException('Cannot replace the checkpoint.');
            }
        } finally {
            if (file_exists($temporary) && !@unlink($temporary)) {
                throw new RuntimeException('Cannot remove the temporary checkpoint.');
            }
        }
    }

    private static function requirePrivatePath(string $path, bool $directory = false, bool $allowLinked = false): array
    {
        clearstatcache(true, $path);
        $stat = @lstat($path);
        $type = $directory ? 0040000 : 0100000;
        $permissions = $directory ? 0700 : 0600;
        if ($stat === false || ($stat['mode'] & 0170000) !== $type
            || ($stat['mode'] & 0777) !== $permissions || (!$directory && !$allowLinked && $stat['nlink'] !== 1)
        ) {
            throw new InvalidArgumentException('Storage must use a private directory (0700) and regular files (0600).');
        }

        return $stat;
    }

    /** @param resource $handle */
    private static function requireSameFile(string $path, mixed $handle): void
    {
        $stat = self::requirePrivatePath($path);
        $opened = fstat($handle);
        if ($opened === false || $opened['ino'] !== $stat['ino'] || $opened['dev'] !== $stat['dev']) {
            throw new RuntimeException('The checkpoint file changed while opening it.');
        }
    }
}
