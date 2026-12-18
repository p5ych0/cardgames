<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Storage;

use P5ych0\CardGames\Game\GameRegistry;
use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Game\Player;
use P5ych0\CardGames\Games\Holdem\HoldemModule;
use P5ych0\CardGames\Storage\JsonSessionStore;
use P5ych0\CardGames\Tests\Support\FilesystemTestCase;

final class CompactCheckpointTest extends FilesystemTestCase
{
    public function testCompactStorageAndExplicitPrettyExportRestoreIdentically(): void
    {
        $game = $this->registry->start('trainer');
        $this->store->create('saved', $game);
        $compact = file_get_contents($this->directory . '/saved.json');
        $pretty = $this->store->export('saved');
        self::assertSame(1, substr_count($compact, "\n"));
        self::assertGreaterThan(strlen($compact), strlen($pretty));
        self::assertSame(json_decode($compact, true, flags: JSON_THROW_ON_ERROR), json_decode($pretty, true, flags: JSON_THROW_ON_ERROR));
        self::assertSame($game->snapshot(), $this->store->load('saved')->snapshot());
    }

    public function testNinePlayersWithMaximumLengthIdsFitAndRoundTrip(): void
    {
        $players = [];
        for ($index = 1; $index <= 9; ++$index) {
            $players[] = new Player('p' . $index . str_repeat('a', 62), str_repeat('N', 200));
        }
        $registry = new GameRegistry([new HoldemModule()]);
        $store = new JsonSessionStore($this->directory, $registry);
        $game = $registry->start('holdem', new GameSetup($players));
        $store->create('nine', $game);
        self::assertLessThan(1048576, filesize($this->directory . '/nine.json'));
        self::assertSame($game->snapshot(), $store->load('nine')->snapshot());
    }
}
