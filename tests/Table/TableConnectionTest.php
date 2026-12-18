<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Table;

use DomainException;
use P5ych0\CardGames\Table\TableActor;
use P5ych0\CardGames\Table\TableMode;
use P5ych0\CardGames\Table\TableOperation;
use P5ych0\CardGames\Table\TableStatus;
use PHPUnit\Framework\TestCase;

final class TableConnectionTest extends TestCase
{
    public function testWaitingDisconnectExpiryReleasesOnlyThatSeatAndResetsReady(): void
    {
        $scenario = new TableScenario();
        $table = $scenario->ready($scenario->create(TableMode::ProfileReserved));
        $table = $scenario->send($table, $scenario->alice, TableOperation::Disconnect);
        self::assertCount(2, $table->seats);
        self::assertFalse($table->seats[0]['ready']);
        $scenario->clock->time += 120;
        $table = $scenario->send($table, TableActor::system(), TableOperation::Expire);
        self::assertCount(1, $table->seats);
        self::assertSame($scenario->bob->playerId, $table->seats[0]['player_id']);
        self::assertFalse($table->seats[0]['ready']);
        self::assertSame(3000, $scenario->funds->available[$scenario->alice->playerId]);
    }

    public function testRunningTimeoutPausesAndReconnectRevokesTheOldController(): void
    {
        $scenario = new TableScenario();
        $table = $scenario->start(TableMode::ProfileReserved);
        $state = $scenario->store->find($table->id)->match()->toArray()['session'];
        $table = $scenario->send($table, $scenario->alice, TableOperation::Disconnect);
        $scenario->clock->time += 1000;
        $table = $scenario->send($table, TableActor::system(), TableOperation::Expire);
        self::assertSame(TableStatus::Paused, $table->status);
        self::assertCount(2, $scenario->funds->holds);
        self::assertSame($state, $scenario->store->find($table->id)->match()->toArray()['session']);
        $new = TableActor::authenticated($scenario->alice->playerId, 'new-controller', 'Alice');
        $table = $scenario->send($table, $new, TableOperation::Reconnect);
        self::assertSame(TableStatus::Running, $table->status);
        self::assertCount(2, $table->game->structured->toArray()['own_cards']);
        self::assertSame($state, $scenario->store->find($table->id)->match()->toArray()['session']);
        $this->expectException(DomainException::class);
        $scenario->service->view($table->id, $scenario->alice);
    }

    public function testActiveLeaveIsAnIntentAndDoesNotReleaseTheHandOrReserve(): void
    {
        $scenario = new TableScenario();
        $table = $scenario->start(TableMode::ProfileReserved);
        $table = $scenario->send($table, $scenario->alice, TableOperation::Leave);
        self::assertTrue($table->seats[0]['leave_after']);
        self::assertCount(2, $table->seats);
        self::assertCount(2, $scenario->funds->holds);
        self::assertSame(1800, $scenario->funds->available[$scenario->alice->playerId]);
    }

    public function testCancellationBeforeGameplayRefundsButAfterGameplayPreservesFunds(): void
    {
        $scenario = new TableScenario();
        $table = $scenario->start(TableMode::ProfileReserved);
        $table = $scenario->send($table, $scenario->owner, TableOperation::Cancel);
        self::assertSame(TableStatus::Settling, $table->status);
        $scenario->send($table, TableActor::system(), TableOperation::Settle);
        self::assertSame(3000, $scenario->funds->available[$scenario->alice->playerId]);
        $table = $scenario->start(TableMode::ProfileReserved);
        $table = $scenario->send($table, $scenario->alice, TableOperation::Act, ['session_id' => $table->sessionId,
            'session_revision' => 0, 'action' => 'call', 'arguments' => []]);
        $state = $scenario->store->find($table->id)->match()->toArray()['session'];
        $table = $scenario->send($table, $scenario->owner, TableOperation::Cancel);
        self::assertSame(TableStatus::Paused, $table->status);
        self::assertSame($state, $scenario->store->find($table->id)->match()->toArray()['session']);
        self::assertCount(2, $scenario->funds->holds);
    }
}
