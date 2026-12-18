<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Table;

use DomainException;
use P5ych0\CardGames\Table\FundingTerms;
use P5ych0\CardGames\Table\TableActor;
use P5ych0\CardGames\Table\TableConfig;
use P5ych0\CardGames\Table\TableMode;
use P5ych0\CardGames\Table\TableOperation;
use P5ych0\CardGames\Table\TableVisibility;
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
