<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Table;

use DomainException;
use P5ych0\CardGames\Table\FundingTerms;
use P5ych0\CardGames\Table\TableActor;
use P5ych0\CardGames\Table\TableConfig;
use P5ych0\CardGames\Table\TableMode;
use P5ych0\CardGames\Table\TableOperation;
use PHPUnit\Framework\TestCase;

final class TableBankTest extends TestCase
{
    private function config(): TableConfig
    {
        return new TableConfig('blackjack', [1], new FundingTerms(TableMode::ProfileReserved, 500),
            ['bank' => 45, 'min-bet' => 10, 'max-bet' => 100, 'hands' => 1, 'bank-policy' => 'reserve_minimum_for_pending_seats']);
    }

    public function testHouseBankIsReservedInFullAndReturnedSeparatelyFromPlayerFunds(): void
    {
        $scenario = new TableScenario();
        $table = $scenario->create(config: $this->config());
        $table = $scenario->send($table, $scenario->alice, TableOperation::Join, ['seat' => 1, 'invite' => null]);
        $table = $scenario->send($table, $scenario->alice, TableOperation::Ready);
        $table = $scenario->send($table, $scenario->owner, TableOperation::Start);
        self::assertSame(19910, $scenario->funds->available[$scenario->owner->playerId]);
        self::assertSame(2000, $scenario->funds->available[$scenario->alice->playerId]);
        self::assertCount(2, $scenario->funds->holds);
        $table = $scenario->send($table, $scenario->alice, TableOperation::Act, ['session_id' => $table->sessionId,
            'session_revision' => 0, 'action' => 'sit-out', 'arguments' => []]);
        $plan = $scenario->store->find($table->id)->settlement();
        self::assertSame([false, true], array_column($plan->toArray()['entries'], 'house'));
        self::assertSame(90, $plan->entries[1]->initial->units);
        self::assertSame(90, $plan->entries[1]->returned->units);
        $scenario->send($table, TableActor::system(), TableOperation::Settle);
        self::assertSame(20000, $scenario->funds->available[$scenario->owner->playerId]);
        self::assertSame(3000, $scenario->funds->available[$scenario->alice->playerId]);
    }

    public function testInsufficientHouseBankLeavesNoActiveReserveOrHalfCreatedSession(): void
    {
        $scenario = new TableScenario();
        $scenario->funds->available[$scenario->owner->playerId] = 89;
        $table = $scenario->create(config: $this->config());
        $table = $scenario->send($table, $scenario->alice, TableOperation::Join, ['seat' => 1, 'invite' => null]);
        $table = $scenario->send($table, $scenario->alice, TableOperation::Ready);
        $before = [$scenario->store->capture(), $scenario->funds->capture()];
        try {
            $scenario->send($table, $scenario->owner, TableOperation::Start);
            self::fail('A match started without its house bank.');
        } catch (DomainException) {
            self::assertSame($before, [$scenario->store->capture(), $scenario->funds->capture()]);
            self::assertNull($scenario->store->find($table->id)->match());
        }
    }
}
