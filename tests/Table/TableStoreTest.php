<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Table;

use DomainException;
use Fiber;
use InvalidArgumentException;
use P5ych0\CardGames\Table\FileTableStore;
use P5ych0\CardGames\Table\TableCodec;
use P5ych0\CardGames\Table\TableCommand;
use P5ych0\CardGames\Table\TableOperation;
use P5ych0\CardGames\Table\TableService;
use P5ych0\CardGames\Tests\Support\FilesystemTestCase;

final class TableStoreTest extends FilesystemTestCase
{
    public function testFileStoreRestartsWithSamePrivateGameAndAtomicRollback(): void
    {
        $scenario = new TableScenario();
        $view = $scenario->start();
        $codec = new TableCodec($scenario->rules);
        $store = new FileTableStore($this->directory, $codec);
        $store->run(function () use ($store, $scenario, $view): void {
            $initial = $scenario->store->find($view->id)->toArray();
            $initial['revision'] = 0;
            $store->insert((new TableCodec($scenario->rules))->decode($initial));
        });
        $other = new FileTableStore($this->directory, $codec);
        $service = new TableService($other, $scenario->rules, $scenario->clock);
        $before = file_get_contents($this->directory . '/tables.json');
        self::assertSame($view->game->structured->toArray(), $service->view($view->id, $scenario->owner)->game->structured->toArray());
        self::assertSame($before, file_get_contents($this->directory . '/tables.json'));
        try {
            $other->run(function () use ($service, $view, $scenario): void {
                $service->execute(new TableCommand($view->id, 0, TableOperation::Act, ['session_id' => $view->sessionId,
                    'session_revision' => 0, 'action' => 'fold', 'arguments' => []]), $scenario->alice);
                throw new DomainException('Abort caller transaction.');
            });
            self::fail('An outer rollback was ignored.');
        } catch (DomainException) {
            self::assertSame($before, file_get_contents($this->directory . '/tables.json'));
        }
        self::assertSame(0700, fileperms($this->directory) & 0777);
        self::assertSame(0600, fileperms($this->directory . '/tables.json') & 0777);
    }

    public function testAnInterleavedFiberCannotObserveOrMutateUncommittedTableState(): void
    {
        $scenario = new TableScenario();
        $table = $scenario->create();
        $fiber = new Fiber(function () use ($scenario, $table): void {
            $scenario->store->transaction()->run(function () use ($scenario, $table): void {
                $scenario->send($table, $scenario->alice, TableOperation::Join, ['seat' => 2, 'invite' => null]);
                Fiber::suspend();
            });
        });
        $fiber->start();
        try {
            $scenario->service->view($table->id, $scenario->owner);
            self::fail('A different coroutine read uncommitted state.');
        } catch (DomainException) {
            self::assertTrue($fiber->isSuspended());
        }
        $fiber->resume();
        self::assertCount(1, $scenario->service->view($table->id, $scenario->owner)->seats);
    }

    public function testConservingButForgedPayoutsCannotBeRestored(): void
    {
        $scenario = new TableScenario();
        $view = $scenario->fold($scenario->start());
        $saved = $scenario->store->find($view->id)->toArray();
        $saved['settlement']['entries'][0]['returned']['units'] -= 10;
        $saved['settlement']['entries'][1]['returned']['units'] += 10;
        $this->expectException(InvalidArgumentException::class);
        (new TableCodec($scenario->rules))->decode($saved);
    }

    public function testWrongSessionOptionsAndFrozenRosterAreRejected(): void
    {
        $scenario = new TableScenario();
        $view = $scenario->start();
        $saved = $scenario->store->find($view->id)->toArray();
        $saved['match']['seats'][0]['number'] = 3;
        $this->expectException(InvalidArgumentException::class);
        (new TableCodec($scenario->rules))->decode($saved);
    }
}
