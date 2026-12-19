<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Table;

use P5ych0\CardGames\Table\TableActor;
use P5ych0\CardGames\Table\TableMode;
use P5ych0\CardGames\Table\TableOperation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ReconfirmationDeadlineTest extends TestCase
{
    public static function boundaries(): array
    {
        return [[599, true], [600, false], [601, false]];
    }

    #[DataProvider('boundaries')]
    public function testUnfundedConfirmationDeadlineSurvivesReadsRestorationAndRepeatedTerms(int $elapsed, bool $live): void
    {
        $s = new TableScenario();
        $table = $s->send($s->create(TableMode::ProfileReserved), $s->alice, TableOperation::Join, ['seat' => 1, 'invite' => null]);
        $table = $s->service->configure($table->id, $table->revision, $s->owner, $table->config);
        $deadline = $s->clock->time + 600;
        self::assertSame($deadline, $s->store->find($table->id)->seat($s->alice->playerId)->confirmationUntil);
        $s->clock->time += 1;
        $table = $s->service->configure($table->id, $table->revision, $s->owner, $table->config);
        self::assertSame($deadline, $s->store->find($table->id)->seat($s->alice->playerId)->confirmationUntil);
        $s->clock->time += $elapsed - 1;
        self::assertSame($live, in_array('ready', $s->service->view($table->id, $s->alice)->actions, true));
        $table = $s->send($table, TableActor::system(), TableOperation::Expire);
        self::assertCount($live ? 1 : 0, $table->seats);
        if ($live) {
            $s->send($table, $s->alice, TableOperation::Ready);
            self::assertNull($s->store->find($table->id)->seat($s->alice->playerId)->confirmationUntil);
            self::assertCount(1, $s->funds->holds);
        } else {
            $s->send($table, TableActor::system(), TableOperation::Expire);
            self::assertCount(0, $s->funds->holds);
        }
    }

    public function testEarlierDisconnectWinsAndPracticeHasNoConfirmationDeadline(): void
    {
        foreach ([TableMode::ProfileReserved, TableMode::Practice] as $mode) {
            $s = new TableScenario();
            $table = $s->send($s->create($mode), $s->alice, TableOperation::Join, ['seat' => 1, 'invite' => null]);
            $table = $s->send($table, $s->alice, TableOperation::Disconnect);
            $table = $s->service->configure($table->id, $table->revision, $s->owner, $table->config);
            $seat = $s->store->find($table->id)->seat($s->alice->playerId);
            self::assertSame($mode === TableMode::Practice ? null : $s->clock->time + 600, $seat->confirmationUntil);
            self::assertNull($seat->waitingExpiry($s->clock->time + 119));
            self::assertSame('disconnect_timeout', $seat->waitingExpiry($s->clock->time + 120));
            $s->clock->time += 120;
            self::assertSame([], $s->send($table, TableActor::system(), TableOperation::Expire)->seats);
        }
    }
}
