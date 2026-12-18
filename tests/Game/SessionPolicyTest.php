<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Game;

use DomainException;
use InvalidArgumentException;
use P5ych0\CardGames\Game\GameCommand;
use P5ych0\CardGames\Game\GameRegistry;
use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Tests\Fixtures\LifecycleModule;
use P5ych0\CardGames\Tests\Fixtures\ProbeModule;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class SessionPolicyTest extends TestCase
{
    public function testAbsentPoliciesLeaveSnapshotAndRandomnessUntouched(): void
    {
        $session = (new GameRegistry([new ProbeModule()]))->start('probe');
        $before = $session->snapshot();
        self::assertFalse($session->timeout('p1', 100));
        self::assertFalse($session->cancel());
        self::assertSame($before, $session->snapshot());
    }

    #[DataProvider('failures')]
    public function testFailedPolicyCanBeRetriedWithoutLeakingRandomness(string $policy, bool $timeout): void
    {
        $registry = new GameRegistry([new LifecycleModule()]);
        $session = $registry->start('lifecycle', GameSetup::numbered(2, ['policy' => $policy]));
        $before = $session->snapshot();
        try {
            $timeout ? $session->timeout('p1', 100) : $session->cancel();
            self::fail('Failed policy was committed.');
        } catch (DomainException | InvalidArgumentException) {
            self::assertSame($before, $session->snapshot());
        }
        $session->act(new GameCommand('p1', 'play', 0));
        self::assertSame(1, $session->revision());
        self::assertSame($before['random'], $session->snapshot()['random']);
        self::assertSame($session->snapshot(), $registry->restore($session->snapshot())->snapshot());
    }

    public static function failures(): array
    {
        return [['fail', true], ['fail', false], ['corrupt', true], ['corrupt', false]];
    }

    public function testUnknownPlayersAndInvalidDeadlinesAreRejected(): void
    {
        $session = (new GameRegistry([new LifecycleModule()]))->start('lifecycle');
        foreach ([['outsider', 100], ['p1', 0]] as [$player, $deadline]) {
            try {
                $session->timeout($player, $deadline);
                self::fail('Invalid timeout accepted.');
            } catch (DomainException | InvalidArgumentException) {
                self::assertSame(0, $session->revision());
            }
        }
    }

    public function testTerminalPoliciesCannotBeAppliedTwice(): void
    {
        $session = (new GameRegistry([new LifecycleModule()]))->start('lifecycle');
        self::assertTrue($session->cancel());
        $before = $session->snapshot();
        try {
            $session->timeout('p1', 100);
            self::fail('Terminal game accepted another policy.');
        } catch (DomainException) {
            self::assertSame($before, $session->snapshot());
        }
    }

    public function testPolicyRevisionCannotOverflow(): void
    {
        $registry = new GameRegistry([new LifecycleModule()]);
        $snapshot = $registry->start('lifecycle')->snapshot();
        $snapshot['revision'] = PHP_INT_MAX;
        $session = $registry->restore($snapshot);
        $this->expectException(RuntimeException::class);
        $session->cancel();
    }
}
