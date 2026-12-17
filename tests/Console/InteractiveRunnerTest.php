<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Console;

use DomainException;
use P5ych0\CardGames\Console\ConsoleApplication;
use P5ych0\CardGames\Storage\SessionStore;
use P5ych0\CardGames\Tests\Support\ConsoleHarness;
use P5ych0\CardGames\Tests\Support\FilesystemTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class InteractiveRunnerTest extends FilesystemTestCase
{
    public function testInteractiveActionsAutosaveAndResume(): void
    {
        $this->store->create('practice', $this->registry->start('trainer', ['seat' => '2']));
        $cli = new ConsoleHarness(new ConsoleApplication($this->registry, $this->store));
        self::assertSame(0, $cli->run(['play', 'practice'], ['bad', '99', '1', 'deal', 'q']));
        self::assertStringContainsString('Unknown action.', $cli->output);
        self::assertStringContainsString('Round: 2/5', $cli->output);
        self::assertStringContainsString('Session saved.', $cli->output);
        self::assertContains('Round: 2/5', $this->store->load('practice')->view()->lines);
        $cli = new ConsoleHarness(new ConsoleApplication($this->registry, $this->store));
        self::assertSame(0, $cli->run(['play', 'practice'], ['finish']));
        self::assertStringContainsString('Session complete.', $cli->output);
        self::assertTrue($this->store->load('practice')->view()->complete);
    }

    #[DataProvider('exitInputs')]
    public function testQuitAndEndOfInputPreserveTheExactCheckpoint(array $input): void
    {
        $this->store->create('practice', $this->registry->start('trainer'));
        $before = file_get_contents($this->directory . '/practice.json');
        $cli = new ConsoleHarness(new ConsoleApplication($this->registry, $this->store));
        self::assertSame(0, $cli->run(['play', 'practice'], $input));
        self::assertStringContainsString('Session saved.', $cli->output);
        self::assertSame($before, file_get_contents($this->directory . '/practice.json'));
    }

    public static function exitInputs(): array
    {
        return [[[]], [['q']], [[' quit ']], [['not-an-action']]];
    }

    public function testCompletedGameDoesNotReadInput(): void
    {
        $session = $this->registry->start('trainer');
        $session->act('finish');
        $this->store->create('finished', $session);
        $read = false;
        $application = new ConsoleApplication($this->registry, $this->store);
        self::assertSame(0, $application->run(['play', 'finished'], static function () use (&$read): ?string {
            $read = true;

            return null;
        }, static function (string $text): void {}, static function (string $text): void {}));
        self::assertFalse($read);
    }

    public function testStaleMenuReloadsStateAfterAnotherProcessFinishes(): void
    {
        $initial = $this->registry->start('trainer');
        $finished = $this->registry->restore($initial->snapshot());
        $finished->act('finish');
        $store = $this->createMock(SessionStore::class);
        $store->expects($this->exactly(2))->method('load')->with('race')->willReturn($initial, $finished);
        $store->expects($this->once())->method('update')->willThrowException(new DomainException('Already complete.'));
        $cli = new ConsoleHarness(new ConsoleApplication($this->registry, $store));
        self::assertSame(0, $cli->run(['play', 'race'], ['deal']));
        self::assertStringContainsString('Action rejected:', $cli->output);
        self::assertStringContainsString('Session complete.', $cli->output);
    }
}
