<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Table;

use DomainException;
use P5ych0\CardGames\Table\FundingTerms;
use P5ych0\CardGames\Table\TableActor;
use P5ych0\CardGames\Table\TableConfig;
use P5ych0\CardGames\Table\TableMode;
use P5ych0\CardGames\Table\TableOperation;
use P5ych0\CardGames\Table\TableStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TableConnectionTest extends TestCase
{
    public function testWaitingDisconnectExpiryReleasesOnlyThatSeatAndResetsReady(): void
    {
        $scenario = new TableScenario();
        $table = $scenario->ready($scenario->create(TableMode::ProfileReserved));
        $waiting = $scenario->store->find($table->id);
        self::assertFalse($waiting->expiryDue($scenario->clock->now() + 599));
        self::assertTrue($waiting->expiryDue($scenario->clock->now() + 600));
        $table = $scenario->send($table, $scenario->alice, TableOperation::Disconnect);
        self::assertCount(2, $table->seats);
        self::assertFalse($table->seats[0]['ready']);
        $scenario->clock->time += 120;
        self::assertTrue($scenario->store->find($table->id)->expiryDue($scenario->clock->now()));
        $table = $scenario->send($table, TableActor::system(), TableOperation::Expire);
        self::assertFalse($scenario->store->find($table->id)->expiryDue($scenario->clock->now()));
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
        self::assertFalse($scenario->store->find($table->id)->expiryDue($scenario->clock->now()));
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
        $config = new TableConfig('ochko', [2, 6], new FundingTerms(TableMode::ProfileReserved, 600));
        $waiting = $scenario->ready($scenario->create(config: $config));
        $table = $scenario->send($waiting, $scenario->owner, TableOperation::Start);
        self::assertSame('shuffle', $table->game->phase);
        $table = $scenario->send($table, $scenario->owner, TableOperation::Cancel);
        self::assertSame(TableStatus::Settling, $table->status);
        $scenario->send($table, TableActor::system(), TableOperation::Settle);
        self::assertSame(3000, $scenario->funds->available[$scenario->alice->playerId]);
        self::assertSame(3000, $scenario->funds->available[$scenario->bob->playerId]);
        self::assertSame([], $scenario->funds->holds);
        $table = $scenario->start(TableMode::ProfileReserved);
        $state = $scenario->store->find($table->id)->match()->toArray()['session'];
        $table = $scenario->send($table, $scenario->owner, TableOperation::Cancel);
        self::assertSame(TableStatus::Paused, $table->status);
        self::assertSame($state, $scenario->store->find($table->id)->match()->toArray()['session']);
        self::assertCount(2, $scenario->funds->holds);
        $table = $scenario->send($table, $scenario->alice, TableOperation::Reconnect);
        $scenario->send($scenario->fold($table), TableActor::system(), TableOperation::Settle);
        self::assertSame(2990, $scenario->funds->available[$scenario->alice->playerId]);
        self::assertSame(3010, $scenario->funds->available[$scenario->bob->playerId]);
        $table = $scenario->start(TableMode::ProfileReserved);
        $table = $scenario->send($table, $scenario->alice, TableOperation::Act, ['session_id' => $table->sessionId,
            'session_revision' => 0, 'action' => 'call', 'arguments' => []]);
        $state = $scenario->store->find($table->id)->match()->toArray()['session'];
        $table = $scenario->send($table, $scenario->owner, TableOperation::Cancel);
        self::assertSame(TableStatus::Paused, $table->status);
        self::assertSame($state, $scenario->store->find($table->id)->match()->toArray()['session']);
        self::assertCount(2, $scenario->funds->holds);
    }

    public static function deadlines(): iterable
    {
        yield 'before grace' => [119, null];
        yield 'grace boundary' => [120, 'disconnect_timeout'];
        yield 'after grace' => [121, 'disconnect_timeout'];
        yield 'before hold expires' => [599, 'disconnect_timeout'];
        yield 'hold boundary' => [600, 'expired'];
    }

    #[DataProvider('deadlines')]
    public function testReconnectCannotEraseAWaitingDeadline(int $elapsed, ?string $reason): void
    {
        $s = new TableScenario();
        $table = $s->create(TableMode::ProfileReserved);
        $table = $s->send($table, $s->alice, TableOperation::Join, ['seat' => 1, 'invite' => null]);
        $table = $s->send($table, $s->alice, TableOperation::Disconnect);
        $s->clock->time += $elapsed;
        $new = TableActor::authenticated($s->alice->playerId, 'replacement', 'Alice');
        $table = $s->send($table, $new, TableOperation::Reconnect);
        $reconnected = $table->revision;
        $table = $s->send($table, TableActor::system(), TableOperation::Expire);
        self::assertSame($reconnected, $table->revision);
        if ($reason === null) {
            self::assertTrue($table->seats[0]['connected']);
            self::assertSame('replacement', $s->store->find($table->id)->seat($new->playerId)->controllerId);
            self::assertSame(1800, $s->funds->available[$new->playerId]);
            self::assertCount(1, $s->funds->holds);

            return;
        }
        self::assertSame([], $table->seats);
        self::assertSame([], $s->funds->holds);
        self::assertSame(3000, $s->funds->available[$new->playerId]);
        self::assertSame(['reserve', 'release:' . $reason], $s->funds->calls);
    }

    public function testFailedReleasePreservesBothSeatAndReservationForRetry(): void
    {
        $s = new TableScenario();
        $table = $s->ready($s->create(TableMode::ProfileReserved));
        $table = $s->send($table, $s->alice, TableOperation::Disconnect);
        $s->clock->time += 120;
        $before = [$s->store->capture(), $s->funds->capture()];
        $s->funds->fail = 'release';
        try {
            $s->send($table, $s->alice, TableOperation::Reconnect);
            self::fail('An expired seat was reclaimed.');
        } catch (DomainException $error) {
            self::assertStringContainsString('Injected failure', $error->getMessage());
            self::assertSame($before, [$s->store->capture(), $s->funds->capture()]);
        }
        $s->funds->fail = null;
        $table = $s->send($table, TableActor::system(), TableOperation::Expire);
        self::assertSame([$s->bob->playerId], array_column($table->seats, 'player_id'));
        self::assertSame(3000, $s->funds->available[$s->alice->playerId]);
    }

    public function testOnlySystemCanDisconnectAnotherActivePlayerWithoutExtendingTheDeadline(): void
    {
        $s = new TableScenario();
        $table = $s->start(TableMode::ProfileReserved);
        try {
            $s->service->disconnectParticipant($table->id, $table->revision, $s->owner, $s->alice->playerId);
            self::fail('The owner disconnected another player.');
        } catch (DomainException) {
            self::assertSame($table->revision, $s->store->find($table->id)->revision());
        }
        $table = $s->service->disconnectParticipant($table->id, $table->revision, TableActor::system(), $s->alice->playerId);
        self::assertFalse($table->seats[0]['connected']);
        self::assertSame([], $table->game->structured->toArray()['own_cards']);
        $s->clock->time += 120;
        try {
            $s->service->disconnectParticipant($table->id, $table->revision, TableActor::system(), $s->alice->playerId);
            self::fail('A repeated disconnect extended the deadline.');
        } catch (DomainException) {
            self::assertSame($s->clock->now(), $s->store->find($table->id)->seat($s->alice->playerId)->disconnectedUntil);
        }
        $table = $s->send($table, TableActor::system(), TableOperation::Expire);
        self::assertSame(TableStatus::Paused, $table->status);
        $table = $s->send($table, $s->alice, TableOperation::Reconnect);
        self::assertSame(TableStatus::Running, $table->status);
        self::assertCount(2, $s->funds->holds);
    }
}
