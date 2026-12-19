<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Table;

use DomainException;
use P5ych0\CardGames\Table\TableActor;
use P5ych0\CardGames\Table\TableMode;
use P5ych0\CardGames\Table\TableOperation;
use P5ych0\CardGames\Table\TableStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class WaitingHoldTest extends TestCase
{
    public static function times(): array
    {
        return [[599, true], [600, false], [601, false]];
    }

    #[DataProvider('times')]
    public function testDisconnectedWaitingSeatRequiresReconnectBeforeLeave(int $elapsed, bool $live): void
    {
        $s = new TableScenario();
        $table = $s->send($s->create(TableMode::ProfileReserved), $s->alice, TableOperation::Join, ['seat' => 1, 'invite' => null]);
        $s->clock->time += 500;
        $table = $s->send($table, $s->alice, TableOperation::Disconnect);
        $s->clock->time += $elapsed - 500;
        self::assertSame([], $s->service->view($table->id, $s->alice)->actions);
        $next = $s->send($table, $s->alice, TableOperation::Reconnect);
        if ($live) {
            self::assertContains('leave', $next->actions);
            $next = $s->send($next, $s->alice, TableOperation::Leave);
        }
        self::assertSame([], $next->seats);
        self::assertSame(['reserve', $live ? 'release:left' : 'release:expired'], $s->funds->calls);
    }

    #[DataProvider('times')]
    public function testOwnerAndSeatUseTheSameDeadlineAsActivation(int $elapsed, bool $live): void
    {
        $s = new TableScenario();
        $table = $s->ready($s->create(TableMode::ProfileReserved));
        $s->clock->time += $elapsed;
        $owner = $s->service->view($table->id, $s->owner);
        $player = $s->service->view($table->id, $s->alice);
        self::assertSame($live, in_array('start', $owner->actions, true));
        self::assertSame($live, in_array('unready', $player->actions, true));
        self::assertSame([$live, $live], array_column($player->seats, 'ready'));
        if ($live) {
            $running = $s->send($table, $s->owner, TableOperation::Start);
            $s->clock->time += 2;
            self::assertSame(TableStatus::Running, $s->send($running, TableActor::system(), TableOperation::Expire)->status);
            self::assertCount(2, $s->funds->holds);

            return;
        }
        $before = [$s->store->capture(), $s->funds->capture()];
        foreach ([[$s->owner, TableOperation::Start], [$s->alice, TableOperation::Unready], [$s->bob, TableOperation::Ready]] as [$actor, $action]) {
            try {
                $s->send($table, $actor, $action);
                self::fail('An expired waiting hold was accepted.');
            } catch (DomainException) {
                self::assertSame($before, [$s->store->capture(), $s->funds->capture()]);
            }
        }
    }

    public function testChangingTermsCannotTurnAnExpiredSeatIntoAnUnfundedSeat(): void
    {
        $s = new TableScenario();
        $table = $s->create(TableMode::ProfileReserved);
        $table = $s->send($table, $s->alice, TableOperation::Join, ['seat' => 1, 'invite' => null]);
        $s->clock->time += 10;
        $table = $s->send($table, $s->bob, TableOperation::Join, ['seat' => 2, 'invite' => null]);
        $s->clock->time += 590;
        $table = $s->service->configure($table->id, $table->revision, $s->owner, $table->config);
        self::assertSame([$s->bob->playerId], array_column($table->seats, 'player_id'));
        self::assertSame(['reserve', 'reserve', 'release:expired', 'release:terms-changed'], $s->funds->calls);
        self::assertSame(3000, $s->funds->available[$s->alice->playerId]);
        $s->send($table, $s->bob, TableOperation::Ready);
        self::assertCount(1, $s->funds->holds);
    }

    public function testExpiredSeatNeedsANewParticipationAndFailedCleanupRollsBack(): void
    {
        $s = new TableScenario();
        $join = ['seat' => 1, 'invite' => null];
        $table = $s->send($s->create(TableMode::ProfileReserved), $s->alice, TableOperation::Join, $join);
        $first = $s->store->find($table->id)->seat($s->alice->playerId);
        $s->clock->time += 600;
        self::assertSame(['leave'], $s->service->view($table->id, $s->alice)->actions);
        $s->funds->fail = 'release';
        $before = [$s->store->capture(), $s->funds->capture()];
        try {
            $s->send($table, TableActor::system(), TableOperation::Expire);
            self::fail('A failed release must keep its seat and hold.');
        } catch (DomainException $error) {
            self::assertSame('Injected failure after release', $error->getMessage());
            self::assertSame($before, [$s->store->capture(), $s->funds->capture()]);
        }
        $s->funds->fail = null;
        $table = $s->send($table, $s->alice, TableOperation::Leave);
        self::assertSame([], $table->seats);
        $table = $s->send($table, $s->alice, TableOperation::Join, $join);
        $next = $s->store->find($table->id)->seat($s->alice->playerId);
        self::assertNotSame($first->participationId, $next->participationId);
        self::assertNotSame($first->reservation->request->id, $next->reservation->request->id);
        self::assertSame(['reserve', 'release:expired', 'reserve'], $s->funds->calls);
        self::assertContains('ready', $table->actions);
    }
}
