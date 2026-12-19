<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Table;

use DomainException;
use Fiber;
use InvalidArgumentException;
use P5ych0\CardGames\Storage\PrivateDocuments;
use P5ych0\CardGames\Table\FileTableStore;
use P5ych0\CardGames\Table\FundingTerms;
use P5ych0\CardGames\Table\TableCodec;
use P5ych0\CardGames\Table\TableCommand;
use P5ych0\CardGames\Table\TableConfig;
use P5ych0\CardGames\Table\TableFilter;
use P5ych0\CardGames\Table\TableMode;
use P5ych0\CardGames\Table\TableOperation;
use P5ych0\CardGames\Table\TableService;
use P5ych0\CardGames\Table\TableStatus;
use P5ych0\CardGames\Tests\Support\FilesystemTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class TableReplayRegressionTest extends FilesystemTestCase
{
    private function reopen(TableScenario $scenario): TableService
    {
        $store = new FileTableStore($this->directory, new TableCodec($scenario->rules));

        return new TableService($store, $scenario->rules, $scenario->clock);
    }

    public static function profiles(): iterable
    {
        yield 'ordinary Durak' => ['durak', 2, 1, 'shuffle', 'shuffle', ['type' => 'uniform'], 'deal'];
        yield 'transfer control' => ['durak-transfer', 2, 1, 'shuffle', 'shuffle', ['type' => 'uniform'], 'deal'];
        yield 'Sochi' => ['preferans-sochi', 3, 2, 'shuffle', 'shuffle', ['type' => 'uniform'], 'cut'];
        yield 'Leningrad' => ['preferans-leningrad', 3, 2, 'shuffle', 'shuffle', ['type' => 'uniform'], 'cut'];
        yield 'Ochko' => ['ochko', 2, 0, 'shuffle', 'shuffle', ['type' => 'uniform'], 'cut'];
        yield 'Holdem' => ['holdem', 2, 0, 'betting', 'call', [], 'betting'];
        yield 'Blackjack' => ['blackjack', 2, 0, 'betting', 'bet', ['amount' => 10], 'betting'];
        yield 'Trainer' => ['trainer', 3, 0, 'dealing', 'deal', [], 'dealing'];
    }

    #[DataProvider('profiles')]
    public function testFirstActionAndRestoration(string $profile, int $count, int $index, string $phase,
        string $action, array $arguments, string $expected): void
    {
        $s = new TableScenario();
        $service = $this->reopen($s);
        $chipGame = in_array($profile, ['holdem', 'blackjack', 'ochko'], true);
        $terms = $chipGame ? new FundingTerms(TableMode::Practice, 600) : new FundingTerms(TableMode::ScoreOnly);
        $config = new TableConfig($profile, [$count], $terms, competitive: $chipGame);
        $table = $service->create($s->owner, $config, 'cards');
        self::assertSame($profile === 'durak-transfer', array_key_exists('transfer-first', $table->config->options));
        $players = array_slice([$s->alice, $s->bob, $s->owner], 0, $count);
        foreach ($players as $position => $actor) {
            $args = ['seat' => $position + 1, 'invite' => null];
            $table = $service->execute(new TableCommand($table->id, $table->revision, TableOperation::Join, $args), $actor);
        }
        foreach ($players as $actor) {
            $table = $service->execute(new TableCommand($table->id, $table->revision, TableOperation::Ready), $actor);
        }
        $table = $service->execute(new TableCommand($table->id, $table->revision, TableOperation::Start), $s->owner);
        self::assertSame(TableStatus::Running, $table->status);
        self::assertSame(0, $table->sessionRevision);
        self::assertSame($phase, $table->game->phase);
        $reopened = $this->reopen($s);
        self::assertSame($table->toArray(), $reopened->view($table->id, $s->owner)->toArray());
        $player = $players[$index];
        $view = $reopened->view($table->id, $player);
        self::assertArrayHasKey($action, $view->game->actions);
        $args = ['session_id' => $view->sessionId, 'session_revision' => $view->sessionRevision,
            'action' => $action, 'arguments' => $arguments];
        $after = $reopened->execute(new TableCommand($view->id, $view->revision, TableOperation::Act, $args), $player);
        self::assertSame(1, $after->sessionRevision);
        self::assertSame($expected, $after->game->phase);
        self::assertSame($after->toArray(), $this->reopen($s)->view($view->id, $player)->toArray());
    }

    public static function tableNames(): iterable
    {
        yield 'manifest identifier' => ['storage'];
        yield 'segment list identifier' => ['segments'];
        yield 'catalogue identifier' => ['tables'];
        yield 'ordinary identifier control' => ['garden'];
    }

    #[DataProvider('tableNames')]
    public function testTableIdentifiersRemainIndependentOfFileMetadata(string $id): void
    {
        $s = new TableScenario();
        $service = $this->reopen($s);
        $config = new TableConfig('trainer', [3], new FundingTerms(TableMode::ScoreOnly));
        $other = $service->create($s->owner, $config, 'unrelated');
        $table = $service->create($s->owner, $config, $id);
        $reopened = $this->reopen($s);
        self::assertSame($other->toArray(), $reopened->view($other->id, $s->owner)->toArray());
        self::assertSame($table->toArray(), $reopened->view($id, $s->owner)->toArray());

        $join = new TableCommand($id, $table->revision, TableOperation::Join, ['seat' => 1, 'invite' => null]);
        $joined = $reopened->execute($join, $s->alice);
        self::assertSame(1, $joined->revision);
        self::assertSame([$s->alice->playerId], array_column($joined->seats, 'player_id'));

        $final = $this->reopen($s);
        self::assertSame($joined->toArray(), $final->view($id, $s->alice)->toArray());
        self::assertSame($other->toArray(), $final->view($other->id, $s->owner)->toArray());
        self::assertCount(2, $final->list($s->owner));
    }

    public function testCatalogueScanUsesTheSameSnapshotEvenIfAnotherWriterCommits(): void
    {
        $s = new TableScenario();
        $store = new FileTableStore($this->directory, new TableCodec($s->rules));
        $writer = $this->reopen($s);
        $config = new TableConfig('trainer', [3], new FundingTerms(TableMode::ScoreOnly));
        $writer->create($s->owner, $config, 'one');
        $second = $writer->create($s->owner, $config, 'two');
        $seen = [];
        foreach ($store->tables() as $table) {
            $seen[$table->id] = $table->status();
            if ($table->id === 'one') {
                $writer->execute(new TableCommand('two', $second->revision, TableOperation::Close), $s->owner);
            }
        }
        self::assertSame(['one' => TableStatus::Waiting, 'two' => TableStatus::Waiting], $seen);
        $closed = $writer->list($s->owner, new TableFilter(status: TableStatus::Closed));
        self::assertSame(['two'], array_column($closed, 'id'));
        $store->run(function () use ($store, $s): void {
            $service = new TableService($store, $s->rules, $s->clock);
            $service->execute(new TableCommand('one', 0, TableOperation::Close), $s->owner);
            $closed = $service->list($s->owner, new TableFilter(status: TableStatus::Closed));
            self::assertSame(['one', 'two'], array_column($closed, 'id'));
        });
    }

    public function testAFlatLegacyCatalogueCannotBeInterpretedAsATableMap(): void
    {
        $s = new TableScenario();
        $old = $s->create();
        $documents = new PrivateDocuments($this->directory);
        $documents->create('tables', ['tables' => $s->store->find($old->id)->toArray()]);
        $this->expectException(InvalidArgumentException::class);
        $this->reopen($s);
    }

    public function testASecondFiberCannotContinueAnUncommittedCatalogueScan(): void
    {
        $s = new TableScenario();
        $store = new FileTableStore($this->directory, new TableCodec($s->rules));
        $service = new TableService($store, $s->rules, $s->clock);
        $config = new TableConfig('trainer', [3], new FundingTerms(TableMode::ScoreOnly));
        $service->create($s->owner, $config, 'one');
        $scan = $store->tables();
        $writer = new Fiber(static function () use ($s, $store, $service, $config): void {
            $store->run(static function () use ($s, $store, $service, $config): void {
                $service->create($s->owner, $config, 'two');
                try {
                    $store->tables();
                    self::fail('An iterator escaped with the working catalogue.');
                } catch (DomainException) {
                    self::assertSame(['one', 'two'], array_column($service->list($s->owner), 'id'));
                }
                Fiber::suspend();
            });
        });
        $writer->start();
        try {
            $scan->current();
            self::fail('An uncommitted table was read from another Fiber.');
        } catch (DomainException) {
            self::assertTrue($writer->isSuspended());
        }
        $writer->resume();
        self::assertSame(['one', 'two'], $store->ids());
    }

    public function testACommittedScanNeverExposesATableFromARolledBackTransaction(): void
    {
        $s = new TableScenario();
        $store = new FileTableStore($this->directory, new TableCodec($s->rules));
        $service = new TableService($store, $s->rules, $s->clock);
        $config = new TableConfig('trainer', [3], new FundingTerms(TableMode::ScoreOnly));
        $service->create($s->owner, $config, 'one');
        $scan = $store->tables();
        try {
            $store->run(static function () use ($s, $service, $config, $scan): void {
                $service->create($s->owner, $config, 'two');
                $scan->current();
                self::fail('A scan started during a write transaction.');
            });
        } catch (DomainException) {
            self::assertSame(['one'], $store->ids());
            self::assertFalse($scan->valid());
        }
    }
}
