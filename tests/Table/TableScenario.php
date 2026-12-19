<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Table;

use P5ych0\CardGames\Table\FundingTerms;
use P5ych0\CardGames\Table\HouseAccount;
use P5ych0\CardGames\Table\MemoryTableStore;
use P5ych0\CardGames\Table\MemoryTransaction;
use P5ych0\CardGames\Table\TableActor;
use P5ych0\CardGames\Table\TableCodec;
use P5ych0\CardGames\Table\TableCommand;
use P5ych0\CardGames\Table\TableConfig;
use P5ych0\CardGames\Table\TableMode;
use P5ych0\CardGames\Table\TableOperation;
use P5ych0\CardGames\Table\TableRules;
use P5ych0\CardGames\Table\TableService;
use P5ych0\CardGames\Table\TableView;

final readonly class TableScenario
{
    public MemoryTableStore $store;
    public TableRules $rules;
    public TableService $service;
    public MutableClock $clock;
    public ReservationLedger $funds;
    public TableActor $owner;
    public TableActor $alice;
    public TableActor $bob;

    public function __construct(?TableRules $rules = null)
    {
        $this->rules = $rules ?? new TableRules(require dirname(__DIR__, 2) . '/config/tables.php');
        $unit = new MemoryTransaction();
        $this->store = new MemoryTableStore(new TableCodec($this->rules), $unit);
        $this->clock = new MutableClock();
        $this->funds = new ReservationLedger($unit, $this->clock);
        $this->owner = TableActor::authenticated('organizer', 'owner-controller', 'Organizer');
        $this->alice = TableActor::authenticated('123', 'alice-controller', 'Alice');
        $this->bob = TableActor::authenticated('7d1f2f50-590a-40e6-baf1-258fbd0b1969', 'bob-controller', 'Bob');
        $this->funds->available = [$this->owner->playerId => 20000, $this->alice->playerId => 3000, $this->bob->playerId => 3000];
        $this->funds->available[HouseAccount::forOwner($this->owner->playerId)] = 20000;
        $this->service = new TableService($this->store, $this->rules, $this->clock, reservations: $this->funds);
    }

    public function create(TableMode $mode = TableMode::Practice, array $options = [], ?TableConfig $config = null): TableView
    {
        return $this->service->create($this->owner, $config ?? new TableConfig('holdem', range(2, 6), new FundingTerms($mode, 600),
            array_replace(['dealer' => 'house', 'cut' => false, 'hands' => 1], $options)));
    }

    public function send(TableView $table, TableActor $actor, TableOperation $operation, array $arguments = []): TableView
    {
        return $this->service->execute(new TableCommand($table->id, $table->revision, $operation, $arguments), $actor);
    }

    public function ready(TableView $table): TableView
    {
        $table = $this->send($table, $this->alice, TableOperation::Join, ['seat' => 2, 'invite' => null]);
        $table = $this->send($table, $this->bob, TableOperation::Join, ['seat' => 5, 'invite' => null]);
        $table = $this->send($table, $this->alice, TableOperation::Ready);

        return $this->send($table, $this->bob, TableOperation::Ready);
    }

    public function start(TableMode $mode = TableMode::Practice, array $options = []): TableView
    {
        return $this->send($this->ready($this->create($mode, $options)), $this->owner, TableOperation::Start);
    }

    public function fold(TableView $table): TableView
    {
        return $this->send($table, $this->alice, TableOperation::Act, ['session_id' => $table->sessionId,
            'session_revision' => $table->sessionRevision, 'action' => 'fold', 'arguments' => []]);
    }
}
