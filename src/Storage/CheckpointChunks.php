<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Storage;

use InvalidArgumentException;
use RuntimeException;
use Throwable;

/** Private bounded segments; the normal checkpoint is the atomic commit pointer. */
final readonly class CheckpointChunks
{
    private const int CHUNK_BYTES = 524288;
    private const int MAX_CHUNKS = 256;

    public function __construct(private string $directory)
    {
    }

    public function encode(string $json): array
    {
        if (strlen($json) > self::CHUNK_BYTES * self::MAX_CHUNKS) {
            throw new InvalidArgumentException('Checkpoint exceeds the segmented storage capacity.');
        }
        $files = [];
        try {
            foreach (str_split($json, self::CHUNK_BYTES) as $chunk) {
                $name = '.segment-' . bin2hex(random_bytes(16));
                $path = $this->directory . '/' . $name;
                $handle = PrivateLock::create($path);
                if ($handle === null) {
                    throw new RuntimeException('Cannot create a private checkpoint segment.');
                }
                $files[] = ['name' => $name, 'bytes' => strlen($chunk), 'sha256' => hash('sha256', $chunk)];
                try {
                    if (fwrite($handle, $chunk) !== strlen($chunk) || !fflush($handle)) {
                        throw new RuntimeException('Cannot write the complete checkpoint segment.');
                    }
                } finally {
                    fclose($handle);
                }
            }
        } catch (Throwable $error) {
            $this->remove($files);
            throw $error;
        }

        return ['storage' => 'private-segments', 'segments' => $files];
    }

    public function decode(array $manifest): string
    {
        $json = '';
        foreach ($this->entries($manifest) as $entry) {
            $json .= $this->read($entry);
        }

        return $json;
    }

    public function isManifest(array $document): bool
    {
        return ($document['storage'] ?? null) === 'private-segments';
    }

    public function entries(array $manifest): array
    {
        if (array_keys($manifest) !== ['storage', 'segments'] || !$this->isManifest($manifest)
            || !is_array($manifest['segments']) || !array_is_list($manifest['segments'])
            || count($manifest['segments']) < 1 || count($manifest['segments']) > self::MAX_CHUNKS
        ) {
            throw new InvalidArgumentException('Invalid checkpoint manifest.');
        }
        $seen = [];
        foreach ($manifest['segments'] as $entry) {
            $this->validateEntry($entry);
            if (isset($seen[$entry['name']])) {
                throw new InvalidArgumentException('Repeated checkpoint segment.');
            }
            $seen[$entry['name']] = true;
        }

        return $manifest['segments'];
    }

    private function validateEntry(mixed $entry): void
    {
        if (!is_array($entry) || array_keys($entry) !== ['name', 'bytes', 'sha256']
            || !is_string($entry['name']) || preg_match('/\A\.segment-[0-9a-f]{32}\z/', $entry['name']) !== 1
            || !is_int($entry['bytes']) || $entry['bytes'] < 1 || $entry['bytes'] > self::CHUNK_BYTES
            || !is_string($entry['sha256']) || preg_match('/\A[0-9a-f]{64}\z/', $entry['sha256']) !== 1
        ) {
            throw new InvalidArgumentException('Invalid checkpoint segment descriptor.');
        }
    }

    private function read(array $entry): string
    {
        $path = $this->directory . '/' . $entry['name'];
        clearstatcache(true, $path);
        $stat = @lstat($path);
        if ($stat === false || ($stat['mode'] & 0177777) !== 0100600 || $stat['nlink'] !== 1) {
            throw new InvalidArgumentException('Checkpoint segments must be private regular files.');
        }
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException('Cannot read checkpoint segment.');
        }
        try {
            $opened = fstat($handle);
            if ($opened === false || $opened['ino'] !== $stat['ino'] || $opened['dev'] !== $stat['dev']) {
                throw new RuntimeException('Checkpoint segment changed while opening.');
            }
            $chunk = stream_get_contents($handle, self::CHUNK_BYTES + 1);
        } finally {
            fclose($handle);
        }
        if ($chunk === false || strlen($chunk) !== $entry['bytes'] || !hash_equals($entry['sha256'], hash('sha256', $chunk))) {
            throw new InvalidArgumentException('Checkpoint segment is truncated or corrupt.');
        }

        return $chunk;
    }

    public function remove(array $entries): void
    {
        foreach ($entries as $entry) {
            $this->validateEntry($entry);
            @unlink($this->directory . '/' . $entry['name']);
        }
    }
}
