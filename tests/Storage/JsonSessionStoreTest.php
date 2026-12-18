<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Storage;

use P5ych0\CardGames\Game\GameCommand;
use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Game\Viewer;
use DomainException;
use InvalidArgumentException;
use OutOfBoundsException;
use P5ych0\CardGames\Game\GameRegistry;
use P5ych0\CardGames\Game\Session;
use P5ych0\CardGames\Storage\JsonSessionStore;
use P5ych0\CardGames\Tests\Support\CounterModule;
use P5ych0\CardGames\Tests\Support\FilesystemTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

final class JsonSessionStoreTest extends FilesystemTestCase
{
    public function testRoundTripAndUpdatePreservePhysicalCardsAcrossStoreInstances(): void
    {
        $session = $this->registry->start('trainer');
        $this->store->create('practice-1', $session);
        $other = new JsonSessionStore($this->directory . '/', $this->registry);
        self::assertSame($session->snapshot(), $other->load('practice-1')->snapshot());
        $updated = $other->update('practice-1', static function (Session $current): void {
            $current->act(new GameCommand('p1', 'deal', $current->revision()));
        });
        self::assertSame($updated->snapshot(), $this->store->load('practice-1')->snapshot());
        self::assertSame(
            $session->snapshot()['state']['deal']['deck']['physical_ids'],
            $updated->snapshot()['state']['deal']['deck']['physical_ids']
        );
        self::assertSame(0700, fileperms($this->directory) & 0777);
        self::assertSame(0600, fileperms($this->directory . '/practice-1.json') & 0777);
        self::assertSame(0600, fileperms($this->directory . '/.practice-1.lock') & 0777);
        self::assertSame([], glob($this->directory . '/.checkpoint-*'));
    }

    public function testOtherModulesPersistThroughTheSameStore(): void
    {
        $registry = new GameRegistry([new CounterModule()]);
        $store = new JsonSessionStore($this->directory, $registry);
        $store->create('counter', $registry->start('counter', GameSetup::numbered(1, ['initial' => 9])));
        $store->update('counter', static function (Session $session): void {
            $session->act(new GameCommand('p1', 'add', $session->revision()));
        });
        self::assertSame(['Value: 10'], $store->load('counter')->view(new Viewer())->lines);
    }

    public function testDuplicateCreateCannotOverwriteProgress(): void
    {
        $session = $this->registry->start('trainer');
        $session->act(new GameCommand('p1', 'deal', $session->revision()));
        $this->store->create('saved', $session);
        $bytes = file_get_contents($this->directory . '/saved.json');
        try {
            $this->store->create('saved', $this->registry->start('trainer'));
            self::fail('Duplicate accepted.');
        } catch (DomainException) {
            self::assertSame($bytes, file_get_contents($this->directory . '/saved.json'));
        }
    }

    public function testFailedMutationLeavesPersistedBytesUntouched(): void
    {
        $this->store->create('saved', $this->registry->start('trainer'));
        $bytes = file_get_contents($this->directory . '/saved.json');
        try {
            $this->store->update('saved', static function (Session $session): void {
                $session->act(new GameCommand('p1', 'deal', $session->revision()));
                throw new RuntimeException('Abort after an in-memory change.');
            });
            self::fail('Failure was swallowed.');
        } catch (RuntimeException) {
            self::assertSame($bytes, file_get_contents($this->directory . '/saved.json'));
            self::assertContains('Round: 0/5', $this->store->load('saved')->view(new Viewer())->lines);
        }
    }

    public function testMissingSessionFails(): void
    {
        $this->expectException(OutOfBoundsException::class);
        $this->store->load('missing');
    }

    #[DataProvider('invalidNames')]
    public function testInvalidNamesCannotEscapeStorage(string $name): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->store->create($name, $this->registry->start('trainer'));
    }

    public static function invalidNames(): array
    {
        return [[''], ['../outside'], ['/absolute'], ['a/b'], ['a.b'], ['-start'], ['name with space'],
            [str_repeat('a', 65)], ["name\0suffix"], ["name\n"], ['сесія']];
    }

    #[DataProvider('invalidJson')]
    public function testInvalidFilesAreNeverRewritten(string $json): void
    {
        $path = $this->directory . '/bad.json';
        file_put_contents($path, $json);
        chmod($path, 0600);
        try {
            $this->store->update('bad', static function (Session $session): void {
                $session->act(new GameCommand('p1', 'deal', $session->revision()));
            });
            self::fail('Invalid file accepted.');
        } catch (InvalidArgumentException) {
            self::assertSame($json, file_get_contents($path));
        }
    }

    public static function invalidJson(): array
    {
        return [['{'], ['null'], ['[]'], ['"text"'], ['{"version":999}'],
            ['{"version":1,"game":"unknown","state":{}}'], [str_repeat(' ', 1048577)]];
    }
}
