<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Console;

use P5ych0\CardGames\Console\ConsoleApplication;
use P5ych0\CardGames\Game\GameRegistry;
use P5ych0\CardGames\Game\Viewer;
use P5ych0\CardGames\Storage\JsonSessionStore;
use P5ych0\CardGames\Tests\Fixtures\DraftModule;
use P5ych0\CardGames\Tests\Support\ConsoleHarness;
use P5ych0\CardGames\Tests\Support\CounterModule;
use P5ych0\CardGames\Tests\Support\FilesystemTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class ModelConsoleTest extends FilesystemTestCase
{
    private function draftConsole(): ConsoleHarness
    {
        $this->registry = new GameRegistry([new DraftModule()]);
        $this->store = new JsonSessionStore($this->directory, $this->registry);

        return new ConsoleHarness(new ConsoleApplication($this->registry, $this->store));
    }

    public function testModelDefinitionDescribesPlayerCountsOptionsChoicesAndRules(): void
    {
        $cli = $this->draftConsole();
        self::assertSame(0, $cli->run(['info', 'draft']));
        foreach (['Players: 2..4', 'Default: 2', 'Allowed player counts: 2, 4', '--packs (integer)',
            'Bounds: 1..4', 'Deal:', 'Flow:', 'Catalog: garden-v1', 'Required adapter capabilities:'] as $text) {
            self::assertStringContainsString($text, $cli->output);
        }
    }

    public function testPromptsUseActorSpecificChoicesAndStopWhenWaitingForOthers(): void
    {
        $cli = $this->draftConsole();
        self::assertSame(0, $cli->run(['new', 'garden', '--players=4', '--packs=2']));
        self::assertSame(0, $cli->run(['play', 'garden', '--as=p1'], ['choose', 'slot99', 'slot2']));
        self::assertStringContainsString('slot2 - Unknown card 2', $cli->output);
        self::assertStringContainsString('Invalid value for slot.', $cli->output);
        self::assertStringContainsString('No actions for this viewer.', $cli->output);
        self::assertSame(1, $this->store->load('garden')->revision());
        self::assertSame(0, $cli->run(['act', 'garden', 'choose', '--as=p4', '--revision=1', '--slot=slot1']));
        self::assertSame(2, $this->store->load('garden')->revision());
    }

    #[DataProvider('cancelInputs')]
    public function testPartialInteractiveInputCannotChangeSavedBytes(array $input): void
    {
        $cli = $this->draftConsole();
        self::assertSame(0, $cli->run(['new', 'garden']));
        $before = file_get_contents($this->directory . '/garden.json');
        self::assertSame(0, $cli->run(['play', 'garden', '--as=p1'], $input));
        self::assertSame($before, file_get_contents($this->directory . '/garden.json'));
        self::assertStringContainsString('Action cancelled.', $cli->output);
    }

    public static function cancelInputs(): array
    {
        return [[['choose']], [['choose', '/cancel']]];
    }

    public function testRevisionIsMandatoryAndAnOriginalRetryCannotApplyAgain(): void
    {
        $cli = new ConsoleHarness(new ConsoleApplication($this->registry, $this->store));
        self::assertSame(0, $cli->run(['new', 'practice']));
        self::assertSame(2, $cli->run(['act', 'practice', 'deal', '--as=p1']));
        self::assertSame(0, $cli->run(['act', 'practice', 'deal', '--as=p1', '--revision=0']));
        $before = file_get_contents($this->directory . '/practice.json');
        self::assertSame(1, $cli->run(['act', 'practice', 'deal', '--as=p1', '--revision=0']));
        self::assertStringContainsString('session changed', $cli->error);
        self::assertSame($before, file_get_contents($this->directory . '/practice.json'));
        self::assertSame(1, $this->store->load('practice')->revision());
    }

    public function testUnsupportedRealtimeModelCannotCreateASessionInThisAdapter(): void
    {
        $registry = new GameRegistry([new CounterModule(capabilities: ['real-time-input'])]);
        $store = new JsonSessionStore($this->directory, $registry);
        $cli = new ConsoleHarness(new ConsoleApplication($registry, $store));
        self::assertSame(1, $cli->run(['new', 'race']));
        self::assertSame([], glob($this->directory . '/*.json'));
        $store->create('external', $registry->start('counter'));
        self::assertSame(1, $cli->run(['play', 'external', '--as=p1']));
        self::assertSame(0, $store->load('external')->revision());
    }

    #[DataProvider('invalidCommonOptions')]
    public function testInvalidHostOptionsNeverCreateState(array $arguments): void
    {
        $cli = new ConsoleHarness(new ConsoleApplication($this->registry, $this->store));
        self::assertSame(2, $cli->run($arguments));
        self::assertSame([], glob($this->directory . '/*.json'));
    }

    public static function invalidCommonOptions(): array
    {
        return [[['new', 'bad', '--players=2']], [['new', 'bad', '--players=-1']], [['new', 'bad', '--players=3.0']],
            [['new', 'bad', '--players=03']], [['new', 'bad', '--as=p9']], [['new', 'bad', '--as=']],
            [['new', 'bad', '--players=3', '--players=3']], [['play', 'missing']],
            [['show', 'missing', '--secret=value']], [['act', 'missing', 'deal', '--as=p1', '--revision=-1']]];
    }

    public function testQuitDetachesWithoutInvokingTheModelsPauseRule(): void
    {
        $cli = new ConsoleHarness(new ConsoleApplication($this->registry, $this->store));
        self::assertSame(0, $cli->run(['new', 'practice']));
        self::assertSame(0, $cli->run(['play', 'practice', '--as=p1'], ['q']));
        self::assertArrayHasKey('deal', $this->store->load('practice')->view(new Viewer('p1'))->actions);
        self::assertFalse($this->store->load('practice')->snapshot()['state']['paused']);
    }
}
