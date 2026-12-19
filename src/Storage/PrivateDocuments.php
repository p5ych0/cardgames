<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Storage;

use DomainException;
use InvalidArgumentException;
use JsonException;
use OutOfBoundsException;
use RuntimeException;
use Throwable;

final class PrivateDocuments
{
    private const int MAX_BYTES = 1048576;
    private readonly string $directory;
    private int $lastLockNanoseconds = 0;

    public function __construct(string $directory, private readonly bool $waitForLock = false)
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

    public function create(string $name, array $document): void
    {
        $this->locked($name, function (string $path) use ($document): void {
            if (file_exists($path) || is_link($path)) {
                throw new DomainException('A session with this name already exists.');
            }
            $this->write($path, $document, true);
        });
    }

    public function load(string $name): array
    {
        return $this->locked($name, fn (string $path): array => $this->read($path), LOCK_SH);
    }

    public function lastLockNanoseconds(): int
    {
        return $this->lastLockNanoseconds;
    }

    /** Private export only: contains hidden cards and the random-stream key. */
    public function export(string $name): string
    {
        return $this->locked($name, fn (string $path): string => json_encode(
            $this->read($path),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT,
            64
        ) . "\n", LOCK_SH);
    }

    /** @param callable(array): array $operation */
    public function update(string $name, callable $operation): array
    {
        return $this->locked($name, function (string $path) use ($operation): array {
            $document = $operation($this->read($path));
            $this->write($path, $document, false);

            return $document;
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
        $started = 0;
        try {
            if (!@flock($lock, $mode | ($this->waitForLock ? 0 : LOCK_NB))) {
                throw new CheckpointBusy('The checkpoint is busy. Retry the complete transaction later.');
            }
            $started = hrtime(true);
            self::requireSameFile($lockPath, $lock);

            return $operation($path);
        } finally {
            $this->lastLockNanoseconds = $started === 0 ? 0 : hrtime(true) - $started;
            // Keep the lock file: unlinking it can let waiters lock different inodes.
            fclose($lock);
        }
    }

    private function read(string $path): array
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
            $chunks = new CheckpointChunks($this->directory);
            if (is_array($checkpoint) && $chunks->isManifest($checkpoint)) {
                $json = $chunks->decode($checkpoint);
                $checkpoint = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
            }
        } catch (JsonException $error) {
            throw new InvalidArgumentException('The checkpoint contains invalid JSON.', previous: $error);
        }
        if (!is_array($checkpoint)) {
            throw new InvalidArgumentException('The checkpoint must contain an object.');
        }

        return $checkpoint;
    }

    private function write(string $path, array $document, bool $create): void
    {
        $json = json_encode($document, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE, 64) . "\n";
        $chunks = new CheckpointChunks($this->directory);
        $old = $create ? [] : json_decode(file_get_contents($path), true, 64, JSON_THROW_ON_ERROR);
        $obsolete = $chunks->isManifest($old) ? $chunks->entries($old) : [];
        $manifest = strlen($json) > self::MAX_BYTES ? $chunks->encode($json) : [];
        try {
            $payload = $manifest === [] ? $json : json_encode($manifest, JSON_THROW_ON_ERROR) . "\n";
            $this->publish($path, $payload, $create);
        } catch (Throwable $error) {
            $chunks->remove($manifest['segments'] ?? []);
            throw $error;
        }
        $chunks->remove($obsolete);
    }

    private function publish(string $path, string $json, bool $create): void
    {
        if (strlen($json) > self::MAX_BYTES) {
            throw new InvalidArgumentException('The checkpoint pointer exceeds the size limit.');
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
