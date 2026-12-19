<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Table;

use InvalidArgumentException;
use P5ych0\CardGames\Table\FundingTerms;
use P5ych0\CardGames\Table\SettlementEntry;
use P5ych0\CardGames\Table\TableActor;
use P5ych0\CardGames\Table\TableCodec;
use P5ych0\CardGames\Table\TableConfig;
use P5ych0\CardGames\Table\TableMode;
use P5ych0\CardGames\Table\TableOperation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class IndividualBuyInTest extends TestCase
{
    public function testFrozenAllocationSurvivesReconnectAndFinalSettlement(): void
    {
        $s = new TableScenario();
        $table = $s->create(config: $this->config());
        foreach ([[$s->alice, 400], [$s->bob, 750], [$s->owner, 1000]] as $index => [$actor, $amount]) {
            $table = $s->send($table, $actor, TableOperation::Join, ['seat' => $index + 1, 'invite' => null, 'buy_in' => $amount]);
        }
        foreach ([$s->alice, $s->bob, $s->owner] as $actor) {
            $table = $s->send($table, $actor, TableOperation::Ready);
        }
        $table = $s->send($table, $s->owner, TableOperation::Start);
        $saved = $s->store->find($table->id)->toArray();
        $map = ['p1' => 400, 'p2' => 750, 'p3' => 1000];
        self::assertSame([400, 750, 1000], array_column($table->seats, 'buy_in'));
        self::assertSame($map, $saved['match']['session']['setup']['initial_stacks']);
        self::assertSame($saved, (new TableCodec($s->rules))->decode($saved)->toArray());
        $table = $s->send($table, $s->alice, TableOperation::Disconnect);
        $alice = TableActor::authenticated($s->alice->playerId, 'replacement', 'Alice');
        $table = $s->send($table, $alice, TableOperation::Reconnect);
        foreach ([$alice, $s->bob] as $actor) {
            $table = $s->send($table, $actor, TableOperation::Act, ['session_id' => $table->sessionId,
                'session_revision' => $table->sessionRevision, 'action' => 'fold', 'arguments' => []]);
        }
        $plan = $s->store->find($table->id)->settlement();
        self::assertSame(4300, array_sum(array_map(static fn (SettlementEntry $entry): int => $entry->initial->units, $plan->entries)));
        self::assertSame(4300, array_sum(array_map(static fn (SettlementEntry $entry): int => $entry->returned->units, $plan->entries)));
        $s->send($table, TableActor::system(), TableOperation::Settle);
        self::assertSame([3000, 2990, 20010], [$s->funds->available[$alice->playerId], $s->funds->available[$s->bob->playerId],
            $s->funds->available[$s->owner->playerId]]);
    }

    public static function changedTerms(): array
    {
        return [[400, false], [499, false], [500, true], [800, true], [801, false], [1000, false]];
    }

    #[DataProvider('changedTerms')]
    public function testReadyMatchesTheNewIntervalAfterAConfigurationChange(int $choice, bool $valid): void
    {
        $s = new TableScenario();
        $table = $s->create(config: $this->config());
        $join = ['seat' => 1, 'invite' => null, 'buy_in' => $choice];
        $table = $s->send($table, $s->alice, TableOperation::Join, $join);
        $table = $s->send($table, $s->alice, TableOperation::Ready);
        $terms = new FundingTerms(TableMode::ProfileReserved, 500, 'individual_buy_in', 800);
        $s->service->configure($table->id, $table->revision, $s->owner, new TableConfig('holdem', [2, 3], $terms));
        $view = $s->service->view($table->id, $s->alice);
        self::assertSame($valid, in_array('ready', $view->actions, true));
        self::assertContains('leave', $view->actions);
        self::assertSame([], $s->funds->holds);
        if (!$valid) {
            try {
                $s->send($view, $s->alice, TableOperation::Ready);
                self::fail('The old contribution was outside the current interval.');
            } catch (InvalidArgumentException) {
                self::assertSame([], $s->funds->holds);
            }
            $view = $s->send($view, $s->alice, TableOperation::Leave);
            $join['buy_in'] = 500;
            $view = $s->send($view, $s->alice, TableOperation::Join, $join);
        }
        self::assertTrue($s->send($view, $s->alice, TableOperation::Ready)->seats[0]['ready']);
        self::assertCount(1, $s->funds->holds);
    }

    public static function invalidAmounts(): array
    {
        return [[399], [1001], [null]];
    }

    #[DataProvider('invalidAmounts')]
    public function testRejectedBuyInCannotCreateASeatOrReservation(?int $amount): void
    {
        $s = new TableScenario();
        $table = $s->create(config: $this->config());
        $before = $s->funds->available;
        try {
            $s->send($table, $s->alice, TableOperation::Join, ['seat' => 1, 'invite' => null, 'buy_in' => $amount]);
            self::fail('An out-of-range or missing contribution was admitted.');
        } catch (InvalidArgumentException) {
            self::assertSame([], $s->store->find($table->id)->seats());
            self::assertSame($before, $s->funds->available);
        }
    }

    public function testIndividualTermsRejectOtherProfiles(): void
    {
        $s = new TableScenario();
        $this->expectException(InvalidArgumentException::class);
        $s->create(config: new TableConfig('blackjack', [2], $this->config()->funding));
    }

    public function testPracticeCheckpointCannotChangeActiveContributionIndependently(): void
    {
        $s = new TableScenario();
        $view = $s->start();
        $saved = $s->store->find($view->id)->toArray();
        ++$saved['seats'][0]['buy_in'];
        $this->expectException(InvalidArgumentException::class);
        (new TableCodec($s->rules))->decode($saved);
    }

    public static function invalidTerms(): array
    {
        return [['continuous_table', 400, 1000, []], ['fixed_stack', 400, 1000, []],
            ['individual_buy_in', 400, 399, []], ['individual_buy_in', 9, 1000, []],
            ['individual_buy_in', 400, 1000, ['stack' => 400]], ['individual_buy_in', 400, 600000000, []]];
    }

    #[DataProvider('invalidTerms')]
    public function testInvalidPolicyBoundsBlindAndSupplyFailBeforeAdmission(string $policy, int $minimum, int $maximum, array $options): void
    {
        $s = new TableScenario();
        $this->expectException(InvalidArgumentException::class);
        $s->create(config: new TableConfig('holdem', [2], new FundingTerms(TableMode::ProfileReserved, $minimum, $policy, $maximum), $options));
    }

    private function config(): TableConfig
    {
        return new TableConfig('holdem', [2, 3], new FundingTerms(TableMode::ProfileReserved, 400, 'individual_buy_in', 1000), ['hands' => 1]);
    }
}
