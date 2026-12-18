<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Table;

use DomainException;
use P5ych0\CardGames\Table\TableActor;
use P5ych0\CardGames\Table\TableMode;
use P5ych0\CardGames\Table\TableOperation;
use P5ych0\CardGames\Table\TableStatus;
use PHPUnit\Framework\TestCase;

final class TableLifecycleTest extends TestCase
{
    public function testPracticeMatchUsesFrozenSparseSeatMappingAndEngineComputedBalances(): void
    {
        $scenario = new TableScenario();
        $empty = $scenario->create();
        self::assertNull($scenario->store->find($empty->id)->match());
        $table = $scenario->send($scenario->ready($empty), $scenario->owner, TableOperation::Start);
        self::assertSame(['p1' => ['player_id' => $scenario->alice->playerId, 'seat' => 2],
            'p2' => ['player_id' => $scenario->bob->playerId, 'seat' => 5]], $table->mapping);
        self::assertSame(0, $table->sessionRevision);
        self::assertCount(3, array_unique([$table->id, $table->matchId, $table->sessionId]));
        $table = $scenario->fold($table);
        self::assertSame(TableStatus::Settling, $table->status);
        $plan = $scenario->store->find($table->id)->settlement();
        self::assertSame([1190, 1210], array_column(array_column($plan->toArray()['entries'], 'returned'), 'units'));
        $finished = $scenario->send($table, TableActor::system(), TableOperation::Settle);
        self::assertSame(TableStatus::Waiting, $finished->status);
        self::assertSame([], $finished->seats);
        self::assertSame($empty->id, $finished->id);
        self::assertCount(1, $finished->history);
        self::assertSame([], $scenario->funds->calls);
    }

    public function testProfileReservedMatchDoesNotChargeAlreadyHeldChipsAgain(): void
    {
        $scenario = new TableScenario();
        $table = $scenario->start(TableMode::ProfileReserved);
        self::assertSame(1800, $scenario->funds->available[$scenario->alice->playerId]);
        self::assertSame(1800, $scenario->funds->available[$scenario->bob->playerId]);
        self::assertSame(['reserve', 'reserve', 'activate', 'activate'], $scenario->funds->calls);
        $table = $scenario->fold($table);
        $scenario->send($table, TableActor::system(), TableOperation::Settle);
        self::assertSame(2990, $scenario->funds->available[$scenario->alice->playerId]);
        self::assertSame(3010, $scenario->funds->available[$scenario->bob->playerId]);
        self::assertSame([], $scenario->funds->holds);
    }

    public function testFailedReservationActivationAndPayoutRollBackEveryParticipant(): void
    {
        foreach (['reserve', 'activate', 'payout'] as $point) {
            $scenario = new TableScenario();
            $table = $scenario->create(TableMode::ProfileReserved);
            if ($point !== 'reserve') {
                $table = $scenario->ready($table);
            }
            if ($point === 'payout') {
                $table = $scenario->fold($scenario->send($table, $scenario->owner, TableOperation::Start));
            }
            $before = [$scenario->store->capture(), $scenario->funds->capture()];
            $scenario->funds->fail = $point;
            try {
                match ($point) {
                    'reserve' => $scenario->send($table, $scenario->alice, TableOperation::Join, ['seat' => 2, 'invite' => null]),
                    'activate' => $scenario->send($table, $scenario->owner, TableOperation::Start),
                    'payout' => $scenario->send($table, TableActor::system(), TableOperation::Settle),
                };
                self::fail('Injected failure was ignored.');
            } catch (DomainException $error) {
                self::assertStringContainsString('Injected failure', $error->getMessage());
                self::assertSame($before, [$scenario->store->capture(), $scenario->funds->capture()]);
            }
        }
    }

    public function testActiveCloseDrainsThroughSettlementThenStartsNoNewMatch(): void
    {
        $scenario = new TableScenario();
        $table = $scenario->start();
        $table = $scenario->send($table, $scenario->owner, TableOperation::Close);
        self::assertTrue($table->draining);
        self::assertSame(TableStatus::Running, $table->status);
        $table = $scenario->fold($table);
        $table = $scenario->send($table, TableActor::system(), TableOperation::Settle);
        self::assertSame(TableStatus::Closed, $table->status);
        $this->expectException(DomainException::class);
        $scenario->send($table, $scenario->alice, TableOperation::Join, ['seat' => 2, 'invite' => null]);
    }
}
