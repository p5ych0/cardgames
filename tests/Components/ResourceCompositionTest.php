<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Components;

use DomainException;
use P5ych0\CardGames\Game\GameCommand;
use P5ych0\CardGames\Game\GameRegistry;
use P5ych0\CardGames\Game\Session;
use P5ych0\CardGames\Game\Viewer;
use P5ych0\CardGames\Runtime\RandomStream;
use P5ych0\CardGames\Storage\JsonSessionStore;
use P5ych0\CardGames\Tests\Fixtures\ResourceModule;
use P5ych0\CardGames\Tests\Support\FilesystemTestCase;

final class ResourceCompositionTest extends FilesystemTestCase
{
    public function testCardsDiceAndChipsRollbackAndResumeAsOneStoredTransaction(): void
    {
        $registry = new GameRegistry([new ResourceModule()], randomFactory: static fn (): RandomStream => RandomStream::seeded('resources'));
        $store = new JsonSessionStore($this->directory, $registry);
        $store->create('spell', $registry->start('resources'));
        $before = $store->load('spell')->snapshot();
        try {
            $store->update('spell', static function (Session $game): void {
                $game->act(new GameCommand('p1', 'cast', 0, ['reject' => true]));
            });
            self::fail('The failed effect must roll back all resources.');
        } catch (DomainException) {
            self::assertSame($before, $store->load('spell')->snapshot());
        }
        $expected = $registry->restore($before);
        for ($revision = 0; $revision < 3; ++$revision) {
            $command = new GameCommand('p1', 'cast', $revision);
            $expected->act($command);
            $store->update('spell', static function (Session $game) use ($command): void {
                $game->act($command);
            });
            self::assertSame($expected->snapshot(), $store->load('spell')->snapshot());
        }
        self::assertTrue($expected->view(new Viewer())->status->isTerminal());
        self::assertSame(['energy' => 0, 'spent' => 6], $expected->snapshot()['state']['chips']);
    }
}
