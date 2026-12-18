<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Storage;

use P5ych0\CardGames\Game\GameRegistry;
use P5ych0\CardGames\Game\Session;

final readonly class JsonSessionStore implements SessionStore
{
    private PrivateDocuments $documents;

    public function __construct(string $directory, private GameRegistry $registry, bool $waitForLock = false)
    {
        $this->documents = new PrivateDocuments($directory, $waitForLock);
    }

    public function create(string $name, Session $session): void
    {
        $snapshot = $session->snapshot();
        $this->registry->restore($snapshot);
        $this->documents->create($name, $snapshot);
    }

    public function load(string $name): Session
    {
        return $this->registry->restore($this->documents->load($name));
    }

    public function lastLockNanoseconds(): int
    {
        return $this->documents->lastLockNanoseconds();
    }

    /** Private export contains hidden cards and the random-stream key. */
    public function export(string $name): string
    {
        return json_encode($this->load($name)->snapshot(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT, 64) . "\n";
    }

    public function update(string $name, callable $operation): Session
    {
        $updated = null;
        $this->documents->update($name, function (array $snapshot) use ($operation, &$updated): array {
            $session = $this->registry->restore($snapshot);
            $operation($session);
            $this->registry->restore($session->snapshot());
            $updated = $session;

            return $session->snapshot();
        });

        return $updated;
    }
}
