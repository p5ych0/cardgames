<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Console;

use P5ych0\CardGames\Console\ConsoleApplication;
use P5ych0\CardGames\Game\Viewer;
use P5ych0\CardGames\Game\GameRegistry;
use P5ych0\CardGames\Storage\JsonSessionStore;
use P5ych0\CardGames\Storage\SessionStore;
use P5ych0\CardGames\Tests\Support\ConsoleHarness;
use P5ych0\CardGames\Tests\Support\CounterModule;
use P5ych0\CardGames\Tests\Support\FilesystemTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

final class ConsoleApplicationTest extends FilesystemTestCase
{
    private function console(): ConsoleHarness
    {
        return new ConsoleHarness(new ConsoleApplication($this->registry, $this->store));
    }

    public function testCreateShowActAndCompleteAcrossApplicationInstances(): void
    {
        $cli = $this->console();
        self::assertSame(0, $cli->run(['new', 'practice', '--game=trainer', '--as=p3']));
        self::assertStringContainsString('Seat: 3 of 3', $cli->output);
        self::assertSame('', $cli->error);
        $cli = $this->console();
        self::assertSame(0, $cli->run(['act', 'practice', 'deal', '--as=p3', '--revision=0']));
        self::assertStringContainsString('Round: 1/5', $cli->output);
        $round = $cli->output;
        self::assertSame(0, $cli->run(['show', 'practice', '--as=p3']));
        self::assertSame($round, $cli->output);
        self::assertSame(0, $cli->run(['act', 'practice', 'finish', '--as=p3', '--revision=1']));
        self::assertStringContainsString('Session complete.', $cli->output);
        self::assertSame(1, $cli->run(['act', 'practice', 'deal', '--as=p3', '--revision=2']));
        self::assertStringContainsString('not available', $cli->error);
        self::assertSame(1, $cli->run(['new', 'practice']));
        self::assertStringContainsString('already exists', $cli->error);
    }

    #[DataProvider('helpCommands')]
    public function testHelpAliases(array $arguments): void
    {
        $cli = $this->console();
        self::assertSame(0, $cli->run($arguments));
        self::assertStringContainsString('play NAME', $cli->output);
    }

    public static function helpCommands(): array
    {
        return [[[]], [['help']], [['--help']], [['-h']]];
    }

    public function testListAndPublicDefaultView(): void
    {
        $cli = $this->console();
        self::assertSame(0, $cli->run(['list']));
        self::assertStringContainsString('trainer - Deal trainer', $cli->output);
        self::assertSame(0, $cli->run(['new', 'default']));
        self::assertStringNotContainsString('Your hand:', $cli->output);
        self::assertStringNotContainsString('[deal]', $cli->output);
    }

    #[DataProvider('invalidCommands')]
    public function testInvalidCommandsReturnUsageErrorWithoutCreatingSessions(array $arguments): void
    {
        $cli = $this->console();
        self::assertSame(2, $cli->run($arguments));
        self::assertNotSame('', $cli->error);
        self::assertSame('', $cli->output);
        self::assertSame([], glob($this->directory . '/*.json'));
    }

    public static function invalidCommands(): array
    {
        return [[['unknown']], [['help', 'extra']], [['list', 'extra']], [['new']], [['show']], [['show', 'a', 'b']],
            [['act', 'a']], [['play']], [['play', 'a', 'b']], [['new', '../bad']], [['new', 'a', '--game=unknown']],
            [['new', 'a', '--seat=4']], [['new', 'a', '--seed=2']], [['new', 'a', '--seat']], [['new', 'a', '--seat=']],
            [['new', 'a', '--seat=1', '--seat=2']], [['new', 'a', 'extra']], [['new', 'a', "--seat=1\n"]],
            [['act', 'a', 'deal', 'extra']]];
    }

    public function testMissingSessionReturnsFailure(): void
    {
        $cli = $this->console();
        self::assertSame(1, $cli->run(['show', 'missing']));
        self::assertStringContainsString('does not exist', $cli->error);
    }

    public function testUnexpectedFailureDoesNotExposePrivateDetails(): void
    {
        $store = $this->createMock(SessionStore::class);
        $store->expects($this->once())->method('load')->willThrowException(new RuntimeException('secret /private/path and hidden cards'));
        $cli = new ConsoleHarness(new ConsoleApplication($this->registry, $store));
        self::assertSame(1, $cli->run(['show', 'any']));
        self::assertStringContainsString('Operation failed.', $cli->error);
        self::assertStringNotContainsString('secret', $cli->error);
        self::assertStringNotContainsString('/private/path', $cli->error);
    }

    public function testOptionsAndActionsRouteToAnIndependentModule(): void
    {
        $registry = new GameRegistry([new CounterModule()]);
        $store = new JsonSessionStore($this->directory, $registry);
        $cli = new ConsoleHarness(new ConsoleApplication($registry, $store));
        self::assertSame(0, $cli->run(['new', 'count', '--initial=4']));
        self::assertSame(0, $cli->run(['act', 'count', 'add', '--as=p1', '--revision=0', '--amount=3']));
        self::assertStringContainsString('Value: 7', $cli->output);
        self::assertSame(0, $cli->run(['play', 'count', '--as=p1'], ['1', '', 'q']));
        self::assertSame(['Value: 8'], $store->load('count')->view(new Viewer())->lines);
    }

    public function testMultipleModelsRequireSelectionBeforeCreatingState(): void
    {
        $registry = new GameRegistry([new CounterModule(), new CounterModule(name: 'another')]);
        $store = new JsonSessionStore($this->directory, $registry);
        $cli = new ConsoleHarness(new ConsoleApplication($registry, $store));
        self::assertSame(2, $cli->run(['new', 'ambiguous']));
        self::assertSame([], glob($this->directory . '/*.json'));
        self::assertSame(0, $cli->run(['new', 'chosen', '--game=another']));
        self::assertSame('another', $store->load('chosen')->gameId);
        self::assertSame(0, $cli->run(['help']));
        self::assertStringNotContainsString('trainer', $cli->output);
        self::assertStringNotContainsString('--seat', $cli->output);
    }
}
