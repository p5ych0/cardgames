<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Table;

use DomainException;
use P5ych0\CardGames\Table\FundingTerms;
use P5ych0\CardGames\Table\SeatReleased;
use P5ych0\CardGames\Table\TableActor;
use P5ych0\CardGames\Table\TableCommand;
use P5ych0\CardGames\Table\TableConfig;
use P5ych0\CardGames\Table\TableMode;
use P5ych0\CardGames\Table\TableOperation;
use P5ych0\CardGames\Table\TableVisibility;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TablePrivacyTest extends TestCase
{
    public function testPrivateInvitationsAreTargetedExpiringAndRevocable(): void
    {
        $scenario = new TableScenario();
        $table = $scenario->create(config: new TableConfig('holdem', [2], new FundingTerms(TableMode::Practice, 600), visibility: TableVisibility::Private));
        self::assertSame([], $scenario->service->list($scenario->alice));
        $grant = $scenario->service->invite($table->id, $table->revision, $scenario->owner, $scenario->alice->playerId, $scenario->clock->time + 20);
        self::assertCount(1, $scenario->service->list($scenario->alice));
        self::assertSame([], $scenario->service->list($scenario->bob));
        self::assertStringNotContainsString($grant->token, json_encode($grant->table->toArray(), JSON_THROW_ON_ERROR));
        try {
            $scenario->send($grant->table, $scenario->bob, TableOperation::Join, ['seat' => 1, 'invite' => $grant->token]);
            self::fail('Invitation was transferred to another player.');
        } catch (DomainException) {
            self::assertSame([], $scenario->store->find($table->id)->seats());
        }
        $table = $scenario->send($grant->table, $scenario->owner, TableOperation::Revoke, ['invitation_id' => $grant->id]);
        self::assertSame([], $scenario->service->list($scenario->alice));
        $grant = $scenario->service->invite($table->id, $table->revision, $scenario->owner, $scenario->alice->playerId, $scenario->clock->time + 20);
        $scenario->clock->time += 20;
        $this->expectException(DomainException::class);
        $scenario->send($grant->table, $scenario->alice, TableOperation::Join, ['seat' => 1, 'invite' => $grant->token]);
    }

    public static function privateDepartures(): iterable
    {
        yield 'late replacement controller' => [TableOperation::Reconnect];
        yield 'voluntary departure' => [TableOperation::Leave];
    }

    #[DataProvider('privateDepartures')]
    public function testRemovalWithoutCurrentInvitationReturnsOnlyAReleaseReceipt(TableOperation $operation): void
    {
        $s = new TableScenario();
        $config = new TableConfig('holdem', [2], new FundingTerms(TableMode::ProfileReserved, 600), visibility: TableVisibility::Private);
        $table = $s->create(config: $config);
        $table = $s->send($table, $s->owner, TableOperation::Join, ['seat' => 1, 'invite' => null]);
        $grant = $s->service->invite($table->id, $table->revision, $s->owner, $s->alice->playerId, $s->clock->now() + 120);
        $table = $s->send($grant->table, $s->alice, TableOperation::Join, ['seat' => 2, 'invite' => $grant->token]);
        $actor = $s->alice;
        if ($operation === TableOperation::Reconnect) {
            $table = $s->send($table, $actor, TableOperation::Disconnect);
            $actor = TableActor::authenticated($actor->playerId, 'new-controller', 'Alice');
        }
        $s->clock->time += 120;
        $receipt = $s->service->execute(new TableCommand($table->id, $table->revision, $operation), $actor);
        self::assertSame(['id' => $table->id, 'revision' => $table->revision + 1, 'seat_released' => true], $receipt->toArray());
        self::assertInstanceOf(SeatReleased::class, $receipt);
        self::assertSame(3000, $s->funds->available[$s->alice->playerId]);
        self::assertSame([$s->owner->playerId], array_column($s->store->find($table->id)->seats(), 'playerId'));
        self::assertCount(1, $s->funds->holds);
        self::assertSame([], $s->service->list($actor));
        $this->expectException(DomainException::class);
        $s->service->view($table->id, $actor);
    }

    public function testViewsAreNonMutatingAndDoNotContainPrivateSessionOrFinancialReferences(): void
    {
        $scenario = new TableScenario();
        $table = $scenario->start(TableMode::ProfileReserved);
        $before = $scenario->store->capture();
        $owner = $scenario->service->view($table->id, $scenario->owner)->toArray();
        $alice = $scenario->service->view($table->id, $scenario->alice)->toArray();
        $bob = $scenario->service->view($table->id, $scenario->bob)->toArray();
        self::assertSame([], $owner['game']['structured']['own_cards']);
        self::assertSame([], $owner['game']['actions']);
        self::assertCount(2, $alice['game']['structured']['own_cards']);
        self::assertNotSame($alice['game']['structured']['own_cards'], $bob['game']['structured']['own_cards']);
        foreach ([$owner, $alice, $bob] as $view) {
            $json = json_encode($view, JSON_THROW_ON_ERROR);
            foreach (['random', 'snapshot', 'controller_id', 'reservation_id', 'participation_id', 'digest'] as $field) {
                self::assertStringNotContainsString('"' . $field . '"', $json);
            }
        }
        self::assertSame($before, $scenario->store->capture());
    }

    public function testOldSessionCannotActInANewMatchEvenWhenItsRevisionMatches(): void
    {
        $scenario = new TableScenario();
        $table = $scenario->start();
        $old = $table->sessionId;
        $table = $scenario->send($scenario->fold($table), TableActor::system(), TableOperation::Settle);
        $table = $scenario->send($scenario->ready($table), $scenario->owner, TableOperation::Start);
        self::assertNotSame($old, $table->sessionId);
        self::assertSame(0, $table->sessionRevision);
        $before = $scenario->store->capture();
        try {
            $scenario->send($table, $scenario->alice, TableOperation::Act, ['session_id' => $old,
                'session_revision' => 0, 'action' => 'fold', 'arguments' => []]);
            self::fail('A stale session command changed the new match.');
        } catch (DomainException) {
            self::assertSame($before, $scenario->store->capture());
        }
    }
}
