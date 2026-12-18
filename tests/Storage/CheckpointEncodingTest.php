<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Storage;

use InvalidArgumentException;
use JsonException;
use P5ych0\CardGames\Game\Game;
use P5ych0\CardGames\Game\Session;
use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Examples\Trainer\TrainerModule;
use P5ych0\CardGames\Runtime\GameServices;
use P5ych0\CardGames\Runtime\RandomStream;
use P5ych0\CardGames\Runtime\SystemClock;
use P5ych0\CardGames\Tests\Support\FilesystemTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class CheckpointEncodingTest extends FilesystemTestCase
{
    #[DataProvider('unreadableStates')]
    public function testCreateNeverCommitsAStateThatTheReaderCannotDecode(array $state): void
    {
        $game = $this->createStub(Game::class);
        $game->method('snapshot')->willReturn($state);
        try {
            $this->store->create('saved', new Session(
                new TrainerModule(),
                (new TrainerModule())->definition(),
                GameSetup::numbered(3, ['hands' => 1]),
                new GameServices(RandomStream::seeded('encoding'), new SystemClock()),
                $game
            ));
            self::fail('Unreadable state was committed.');
        } catch (InvalidArgumentException | JsonException) {
            self::assertFileDoesNotExist($this->directory . '/saved.json');
            self::assertSame([], glob($this->directory . '/.checkpoint-*'));
        }
        $valid = $this->registry->start('trainer');
        $this->store->create('saved', $valid);
        self::assertSame($valid->snapshot(), $this->store->load('saved')->snapshot());
    }

    public static function unreadableStates(): array
    {
        $deep = [];
        for ($level = 0; $level < 70; ++$level) {
            $deep = ['child' => $deep];
        }

        return [[['payload' => str_repeat('x', 1048576)]], [$deep], [['payload' => "\xFF"]]];
    }
}
