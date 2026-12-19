<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Table;

use DomainException;
use P5ych0\CardGames\Table\TableActor;
use P5ych0\CardGames\Table\TableMode;
use PHPUnit\Framework\TestCase;

final class WaitingSeatReleaseTest extends TestCase
{
    public function testReleaseRequiresSystemAuthorityAndCurrentRevisionAndRollsBackPartialRemoval(): void
    {
        $s = new TableScenario();
        $view = $s->ready($s->create(TableMode::ProfileReserved));
        $system = TableActor::system();
        $player = $s->alice->playerId;
        $rev = $view->revision;
        foreach ([[$s->owner, $rev, [$player]], [$system, $rev - 1, [$player]], [$system, $rev, []],
            [$system, $rev, [$player, 'absent']]] as [$actor, $revision, $targets]) {
            try {
                $s->service->releaseWaitingSeats($view->id, $revision, $actor, ...$targets);
                self::fail('Invalid release was accepted.');
            } catch (DomainException) {
                self::assertCount(2, $s->funds->holds);
                self::assertSame(1800, $s->funds->available[$player]);
                self::assertSame($rev, $s->store->find($view->id)->revision());
                self::assertTrue($s->store->find($view->id)->seat($player)->ready);
            }
        }

        $s->service->releaseWaitingSeats($view->id, $rev, $system, $player);
        $table = $s->store->find($view->id);
        self::assertSame($rev + 1, $table->revision());
        self::assertNull($table->seat($player));
        self::assertFalse($table->seat($s->bob->playerId)->ready);
        self::assertSame(3000, $s->funds->available[$player]);
        self::assertCount(1, $s->funds->holds);
        self::assertContains('release:access_lost', $s->funds->calls);
    }

    public function testEvenTheSystemCannotReleaseAnActiveParticipant(): void
    {
        $s = new TableScenario();
        $view = $s->start(TableMode::ProfileReserved);
        $this->expectException(DomainException::class);
        $s->service->releaseWaitingSeats($view->id, $view->revision, TableActor::system(), $s->alice->playerId);
    }

    public function testConcurrentLossOfAccessAndReservationExpiryUsesTheDeadlineReason(): void
    {
        $s = new TableScenario();
        $view = $s->ready($s->create(TableMode::ProfileReserved));
        $s->clock->time += 600;
        $s->service->releaseWaitingSeats($view->id, $view->revision, TableActor::system(), $s->alice->playerId, $s->bob->playerId);
        self::assertSame(['release:expired', 'release:expired'], array_slice($s->funds->calls, -2));
        self::assertSame([], $s->store->find($view->id)->seats());
        self::assertSame([], $s->funds->holds);
    }
}
