<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Table;

use P5ych0\CardGames\Table\FundingTerms;
use P5ych0\CardGames\Table\TableActor;
use P5ych0\CardGames\Table\TableConfig;
use P5ych0\CardGames\Table\TableMode;
use P5ych0\CardGames\Table\TableOperation;
use P5ych0\CardGames\Table\TableStatus;
use PHPUnit\Framework\TestCase;

final class TableScoreOnlyTest extends TestCase
{
    public function testTrainerCompletesWithoutAnyReservationAdapterCallAndKeepsExactScores(): void
    {
        $scenario = new TableScenario();
        $table = $scenario->create(config: new TableConfig('trainer', [3], new FundingTerms(TableMode::ScoreOnly)));
        foreach ([$scenario->alice, $scenario->bob, $scenario->owner] as $index => $actor) {
            $table = $scenario->send($table, $actor, TableOperation::Join, ['seat' => $index + 1, 'invite' => null]);
        }
        foreach ([$scenario->alice, $scenario->bob, $scenario->owner] as $actor) {
            $table = $scenario->send($table, $actor, TableOperation::Ready);
        }
        $table = $scenario->send($table, $scenario->owner, TableOperation::Start);
        $table = $scenario->send($table, $scenario->alice, TableOperation::Act, ['session_id' => $table->sessionId,
            'session_revision' => 0, 'action' => 'finish', 'arguments' => []]);
        $plan = $scenario->store->find($table->id)->settlement();
        self::assertSame([], $plan->entries);
        self::assertCount(3, $plan->scores);
        self::assertSame($scenario->alice->playerId, $plan->scores[0]->playerId);
        self::assertSame(['numerator' => 10, 'denominator' => 1], $plan->scores[0]->toArray()['components']['Cards']);
        $table = $scenario->send($table, TableActor::system(), TableOperation::Settle);
        self::assertSame(TableStatus::Waiting, $table->status);
        self::assertSame([], $scenario->funds->calls);
    }
}
