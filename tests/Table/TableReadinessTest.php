<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Table;

use DomainException;
use P5ych0\CardGames\Table\FundingTerms;
use P5ych0\CardGames\Table\Table;
use P5ych0\CardGames\Table\TableActor;
use P5ych0\CardGames\Table\TableCommand;
use P5ych0\CardGames\Table\TableConfig;
use P5ych0\CardGames\Table\TableMode;
use P5ych0\CardGames\Table\TableOperation;
use P5ych0\CardGames\Table\TableService;
use PHPUnit\Framework\TestCase;

final class TableReadinessTest extends TestCase
{
    public function testChangingTermsReleasesHoldsAndRequiresExplicitNewConsent(): void
    {
        $scenario = new TableScenario();
        $table = $scenario->ready($scenario->create(TableMode::ProfileReserved));
        $config = new TableConfig('holdem', range(2, 6), new FundingTerms(TableMode::ProfileReserved, 1000), ['hands' => 1]);
        $table = $scenario->service->configure($table->id, $table->revision, $scenario->owner, $config);
        self::assertSame([false, false], array_column($table->seats, 'ready'));
        self::assertSame([], $scenario->funds->holds);
        self::assertSame(3000, $scenario->funds->available[$scenario->alice->playerId]);
        $table = $scenario->send($table, $scenario->alice, TableOperation::Ready);
        self::assertSame(1000, $scenario->funds->available[$scenario->alice->playerId]);
        self::assertSame(3000, $scenario->funds->available[$scenario->bob->playerId]);
        $this->expectException(DomainException::class);
        $scenario->send($table, $scenario->owner, TableOperation::Start);
    }

    public function testRosterChangeClearsEveryConfirmationAndRejectsDuplicateOccupancy(): void
    {
        $scenario = new TableScenario();
        $table = $scenario->ready($scenario->create(TableMode::ProfileReserved));
        $before = $scenario->store->capture();
        try {
            $scenario->send($table, $scenario->alice, TableOperation::Join, ['seat' => 3, 'invite' => null]);
            self::fail('A player acquired a second seat.');
        } catch (DomainException) {
            self::assertSame($before, $scenario->store->capture());
        }
        $table = $scenario->send($table, $scenario->alice, TableOperation::Leave);
        self::assertFalse($table->seats[0]['ready']);
        self::assertSame(3000, $scenario->funds->available[$scenario->alice->playerId]);
        $this->expectException(DomainException::class);
        $scenario->send($table, $scenario->bob, TableOperation::Join, ['seat' => 7, 'invite' => null]);
    }

    public function testNextHandRequiresSeparateUnanimousConsentWithoutNewReservations(): void
    {
        $scenario = new TableScenario();
        $table = $scenario->fold($scenario->start(TableMode::ProfileReserved, ['hands' => 3]));
        self::assertSame('between', $table->game->phase);
        self::assertArrayNotHasKey('next', $table->game->actions);
        $calls = $scenario->funds->calls;
        $args = ['session_id' => $table->sessionId, 'round' => 1];
        $table = $scenario->send($table, $scenario->alice, TableOperation::ReadyNext, $args);
        try {
            $scenario->send($table, $scenario->alice, TableOperation::Act, ['session_id' => $table->sessionId,
                'session_revision' => $table->sessionRevision, 'action' => 'next', 'arguments' => []]);
            self::fail('One player started the next hand without unanimous consent.');
        } catch (DomainException) {
            self::assertSame(['p1'], $table->readyNext);
        }
        $table = $scenario->send($table, $scenario->bob, TableOperation::ReadyNext, $args);
        self::assertArrayHasKey('next', $table->game->actions);
        $table = $scenario->send($table, $scenario->alice, TableOperation::Act, ['session_id' => $table->sessionId,
            'session_revision' => $table->sessionRevision, 'action' => 'next', 'arguments' => []]);
        self::assertSame([], $table->readyNext);
        $table = $scenario->send($table, $scenario->bob, TableOperation::Act, ['session_id' => $table->sessionId,
            'session_revision' => $table->sessionRevision, 'action' => 'fold', 'arguments' => []]);
        self::assertSame('between', $table->game->phase);
        self::assertSame([], $table->readyNext);
        self::assertSame($calls, $scenario->funds->calls);
    }

    public function testPausedAdmissionPreservesLeaveAndRejectsPreviouslyAvailablePreparation(): void
    {
        $s = new TableScenario();
        $ready = $s->ready($s->create());
        $paused = new TableService($s->store, $s->rules, $s->clock,
            canPrepare: static fn (Table $table, TableActor $actor): bool => false);
        self::assertSame(['leave'], $paused->view($ready->id, $s->alice)->actions);
        self::assertSame(['close'], $paused->view($ready->id, $s->owner)->actions);
        $before = $s->store->capture();
        try {
            $paused->execute(new TableCommand($ready->id, $ready->revision, TableOperation::Unready), $s->alice);
            self::fail('A suspended participant cannot change readiness.');
        } catch (DomainException) {
            self::assertSame($before, $s->store->capture());
        }
        $left = $paused->execute(new TableCommand($ready->id, $ready->revision, TableOperation::Leave), $s->alice);
        self::assertCount(1, $left->seats);
        self::assertContains('join', $s->service->view($ready->id, $s->alice)->actions);
    }
}
