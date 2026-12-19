<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Table;

use DomainException;
use InvalidArgumentException;
use P5ych0\CardGames\Runtime\TableRegistryFactory;
use P5ych0\CardGames\Table\FundingTerms;
use P5ych0\CardGames\Table\SettlementEntry;
use P5ych0\CardGames\Table\TableActor;
use P5ych0\CardGames\Table\TableCodec;
use P5ych0\CardGames\Table\TableConfig;
use P5ych0\CardGames\Table\TableMode;
use P5ych0\CardGames\Table\TableMatch;
use P5ych0\CardGames\Table\TableOperation;
use P5ych0\CardGames\Table\TableRules;
use P5ych0\CardGames\Table\TableStatus;
use P5ych0\CardGames\Tests\Fixtures\LifecycleModule;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TablePolicyTest extends TestCase
{
    private function start(string $policy = 'finish'): array
    {
        $factories = new TableRegistryFactory(['lifecycle' => static fn (): LifecycleModule => new LifecycleModule()], ['lifecycle' => []]);
        $s = new TableScenario(new TableRules($factories, ['lifecycle']));
        $table = $s->create(config: new TableConfig('lifecycle', [2, 6], new FundingTerms(TableMode::ProfileReserved, 600), ['policy' => $policy]));
        $table = $s->send($s->ready($table), $s->owner, TableOperation::Start);

        return [$s, $table];
    }

    #[DataProvider('terminalEvents')]
    public function testModelPolicySettlesExactBalancesAndScores(string $event): void
    {
        [$s, $table] = $this->start();
        $table = $s->send($table, $s->alice, TableOperation::Act, ['session_id' => $table->sessionId,
            'session_revision' => 0, 'action' => 'play', 'arguments' => []]);
        if ($event === 'timeout') {
            $table = $s->send($table, $s->alice, TableOperation::Disconnect);
            $s->clock->time += 120;
            $table = $s->send($table, TableActor::system(), TableOperation::Expire);
        } else {
            $table = $s->send($table, $s->owner, TableOperation::Cancel);
        }
        self::assertSame(TableStatus::Settling, $table->status);
        $plan = $s->store->find($table->id)->settlement();
        self::assertSame('policy-complete', $plan->outcome);
        self::assertSame([1180, 1220], array_map(static fn (SettlementEntry $entry): int => $entry->returned->units, $plan->entries));
        self::assertSame(['numerator' => 7, 'denominator' => 3], $plan->scores[0]->toArray()['components']['Contract']);
        $snapshot = $s->store->find($table->id)->toArray();
        self::assertSame($snapshot, (new TableCodec($s->rules))->decode($snapshot)->toArray());
        $s->send($table, TableActor::system(), TableOperation::Settle);
        self::assertSame(2980, $s->funds->available[$s->alice->playerId]);
        self::assertSame(3020, $s->funds->available[$s->bob->playerId]);
        self::assertSame([], $s->funds->holds);
    }

    public static function terminalEvents(): array
    {
        return [['timeout'], ['cancel']];
    }

    public function testTimeoutCanContinueOncePerDisconnectAndClearsRoundConsent(): void
    {
        [$s, $table] = $this->start('continue');
        $table = $s->send($table, $s->bob, TableOperation::ReadyNext, ['session_id' => $table->sessionId, 'round' => 1]);
        $table = $s->send($table, $s->alice, TableOperation::Disconnect);
        $early = $s->send($table, TableActor::system(), TableOperation::Expire);
        self::assertSame($table->revision, $early->revision);
        self::assertSame(0, $early->sessionRevision);
        self::assertFalse($s->store->find($table->id)->expiryDue($s->clock->now()));
        $s->clock->time += 120;
        self::assertTrue($s->store->find($table->id)->expiryDue($s->clock->now()));
        $table = $s->send($early, TableActor::system(), TableOperation::Expire);
        self::assertSame(TableStatus::Running, $table->status);
        self::assertFalse($s->store->find($table->id)->expiryDue($s->clock->now() + 600));
        self::assertSame(1, $table->sessionRevision);
        $match = $s->store->find($table->id)->match();
        self::assertSame([], $match->readyPlayers());
        self::assertSame('p1', $match->toArray()['session']['state']['timed_out']);
        self::assertSame($s->store->find($table->id)->seat($s->alice->playerId)->disconnectedUntil, $match->toArray()['session']['state']['deadline']);
        $processed = $table->revision;
        $table = $s->send($table, TableActor::system(), TableOperation::Expire);
        self::assertSame($processed, $table->revision);
        self::assertSame($match->toArray(), $s->store->find($table->id)->match()->toArray());
        $table = $s->send($table, $s->alice, TableOperation::Reconnect);
        $table = $s->send($table, $s->alice, TableOperation::Disconnect);
        $s->clock->time += 120;
        $table = $s->send($table, TableActor::system(), TableOperation::Expire);
        self::assertSame(2, $table->sessionRevision);
        self::assertCount(2, $s->funds->holds);
    }

    public function testLateReconnectProcessesDueTimeoutBeforeReplacingController(): void
    {
        [$s, $table] = $this->start();
        $table = $s->send($table, $s->alice, TableOperation::Disconnect);
        $s->clock->time += 120;
        $new = TableActor::authenticated($s->alice->playerId, 'replacement', 'Alice');
        $table = $s->send($table, $new, TableOperation::Reconnect);
        self::assertSame(1, $table->sessionRevision);
        self::assertSame(TableStatus::Settling, $table->status);
        $table = $s->send($table, TableActor::system(), TableOperation::Expire);
        self::assertSame(1, $table->sessionRevision);
        $s->send($table, TableActor::system(), TableOperation::Settle);
        self::assertSame(2980, $s->funds->available[$s->alice->playerId]);
        self::assertSame(3020, $s->funds->available[$s->bob->playerId]);
        self::assertSame([], $s->funds->holds);
    }

    #[DataProvider('failedEvents')]
    public function testRejectedPolicyRollsBackEntireTableRandomnessAndFunds(string $policy, string $event): void
    {
        [$s, $table] = $this->start($policy);
        $table = $s->send($table, $s->alice, TableOperation::Act, ['session_id' => $table->sessionId,
            'session_revision' => 0, 'action' => 'play', 'arguments' => []]);
        $table = $s->send($table, $s->alice, TableOperation::Disconnect);
        $s->clock->time += 120;
        $before = $s->store->find($table->id)->toArray();
        $funds = $s->funds->capture();
        try {
            $s->send($table, $event === 'timeout' ? TableActor::system() : $s->owner,
                $event === 'timeout' ? TableOperation::Expire : TableOperation::Cancel);
            self::fail('A failed model policy committed.');
        } catch (DomainException | InvalidArgumentException) {
            self::assertSame($before, $s->store->find($table->id)->toArray());
            self::assertSame($funds, $s->funds->capture());
        }
    }

    public static function failedEvents(): array
    {
        return [['fail', 'timeout'], ['fail', 'cancel'], ['corrupt', 'timeout'], ['corrupt', 'cancel']];
    }

    public function testOnlyOwnerCanCancelAndOnlySystemCanExpire(): void
    {
        [$s, $table] = $this->start();
        foreach ([TableOperation::Cancel, TableOperation::Expire] as $operation) {
            try {
                $s->send($table, $s->alice, $operation);
                self::fail('Unauthorized lifecycle event accepted.');
            } catch (DomainException) {
                self::assertSame($table->revision, $s->store->find($table->id)->revision());
            }
        }
    }

    public function testBeforeGameplayCancellationStillRefundsOriginalContributions(): void
    {
        [$s, $table] = $this->start();
        $table = $s->send($table, $s->owner, TableOperation::Cancel);
        self::assertSame('cancelled', $s->store->find($table->id)->settlement()->outcome);
        $s->send($table, TableActor::system(), TableOperation::Settle);
        self::assertSame(3000, $s->funds->available[$s->alice->playerId]);
        self::assertSame(3000, $s->funds->available[$s->bob->playerId]);
    }
    public function testLifecycleCheckpointDetachesConsentAndTimeoutReferences(): void
    {
        [$s, $table] = $this->start('continue');
        $match = $s->store->find($table->id)->match();
        $session = $s->rules->registry($match->config)->restore($match->toArray()['session']);
        $ready = 1;
        $deadline = 100;
        $copy = new TableMatch($match->context, $match->config, $match->roster, $session, $match->houseReservation,
            ['p2' => &$ready], ['p1' => &$deadline]);
        $ready = 99;
        $deadline = 200;
        $snapshot = $copy->toArray();
        self::assertSame(['p2' => 1], $snapshot['ready_next']);
        self::assertSame(['p1' => 100], $snapshot['timeouts']);
        $snapshot['timeouts']['p1'] = 999;
        self::assertSame(['p1' => 100], $copy->toArray()['timeouts']);
    }

    #[DataProvider('invalidTimeouts')]
    public function testInvalidTimeoutCheckpointsAreRejected(array $timeouts): void
    {
        [$s, $table] = $this->start('continue');
        $snapshot = $s->store->find($table->id)->toArray();
        $snapshot['match']['timeouts'] = $timeouts;
        $this->expectException(InvalidArgumentException::class);
        (new TableCodec($s->rules))->decode($snapshot);
    }

    public static function invalidTimeouts(): array
    {
        return [[['outsider' => 100]], [['p1' => 0]], [['p1' => '100']]];
    }

}
