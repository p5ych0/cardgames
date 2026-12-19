<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Storage;

use InvalidArgumentException;
use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Game\Player;
use P5ych0\CardGames\Storage\CheckpointChunks;
use P5ych0\CardGames\Storage\PrivateDocuments;
use P5ych0\CardGames\Tests\Support\FilesystemTestCase;

final class SegmentedCheckpointTest extends FilesystemTestCase
{
    public function testOversizedValidStateUsesBoundedPrivateSegmentsAndAtomicPointer(): void
    {
        $players = [];
        foreach (['p1', 'p2', 'p3'] as $id) {
            $players[] = new Player($id, str_repeat('N', 400000));
        }
        $game = $this->registry->start('trainer', new GameSetup($players));
        $this->store->create('large', $game);
        $manifest = json_decode(file_get_contents($this->directory . '/large.json'), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame('private-segments', $manifest['storage']);
        self::assertLessThan(1048576, filesize($this->directory . '/large.json'));
        foreach ($manifest['segments'] as $entry) {
            $path = $this->directory . '/' . $entry['name'];
            self::assertLessThanOrEqual(524288, filesize($path));
            self::assertSame(0600, fileperms($path) & 0777);
        }
        self::assertSame($game->snapshot(), $this->store->load('large')->snapshot());
    }

    public function testCorruptOrMissingSegmentCannotProduceAPartialGame(): void
    {
        $chunks = new CheckpointChunks($this->directory);
        $manifest = $chunks->encode(str_repeat('x', 600000));
        $path = $this->directory . '/' . $manifest['segments'][0]['name'];
        file_put_contents($path, 'truncated');
        try {
            $chunks->decode($manifest);
            self::fail('Truncated segment accepted.');
        } catch (InvalidArgumentException) {
            self::assertCount(2, $manifest['segments']);
        }
        unlink($path);
        $this->expectException(InvalidArgumentException::class);
        $chunks->decode($manifest);
    }

    public function testManifestCannotEscapeItsDirectoryOrRepeatASegment(): void
    {
        $chunks = new CheckpointChunks($this->directory);
        $manifest = $chunks->encode('private');
        $duplicate = $manifest;
        $duplicate['segments'][] = $duplicate['segments'][0];
        $escape = $manifest;
        $escape['segments'][0]['name'] = '../outside';
        foreach ([$duplicate, $escape] as $bad) {
            try {
                $chunks->decode($bad);
                self::fail('Invalid manifest accepted.');
            } catch (InvalidArgumentException) {
                self::assertSame('private', $chunks->decode($manifest));
            }
        }
    }

    public function testOnlyACompleteManifestOwnsSegmentsForCleanup(): void
    {
        $chunks = new CheckpointChunks($this->directory);
        $live = $chunks->encode('owned elsewhere');
        $documents = new PrivateDocuments($this->directory);
        $documents->create('ordinary', ['segments' => $live['segments']]);
        $documents->update('ordinary', static fn (array $previous): array => ['updated' => true]);
        self::assertSame('owned elsewhere', $chunks->decode($live));
        self::assertSame(['updated' => true], $documents->load('ordinary'));
    }

    public function testMalformedManifestCannotBeReplacedOrTriggerPartialCleanup(): void
    {
        $documents = new PrivateDocuments($this->directory);
        $documents->create('invalid', []);
        $chunks = new CheckpointChunks($this->directory);
        $manifest = $chunks->encode('untouched');
        $bad = $manifest;
        $bad['segments'][] = ['name' => 'bad'];
        $file = $this->directory . '/invalid.json';
        $json = json_encode($bad, JSON_THROW_ON_ERROR);
        file_put_contents($file, $json);
        try {
            $documents->update('invalid', static fn (array $previous): array => []);
            self::fail('Malformed pointer was overwritten.');
        } catch (InvalidArgumentException) {
            self::assertSame('untouched', $chunks->decode($manifest));
            self::assertSame($json, file_get_contents($file));
        }
    }
}
