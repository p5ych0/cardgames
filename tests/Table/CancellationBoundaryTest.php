<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Table;

use DomainException;
use P5ych0\CardGames\Game\GameCommand;
use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Runtime\TableRegistryFactory;
use P5ych0\CardGames\Table\FundingTerms;
use P5ych0\CardGames\Table\TableActor;
use P5ych0\CardGames\Table\TableConfig;
use P5ych0\CardGames\Table\TableMode;
use P5ych0\CardGames\Table\TableOperation;
use P5ych0\CardGames\Table\TableRules;
use P5ych0\CardGames\Table\TableStatus;
use P5ych0\CardGames\Tests\Fixtures\DraftModule;
use P5ych0\CardGames\Tests\Support\DealScenario;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CancellationBoundaryTest extends TestCase
{
    public function testOwnerParticipantCannotRefundADealtHandBeforeTheirFirstAction(): void
    {
        $s = new TableScenario();
        $table = $s->create(TableMode::ProfileReserved);
        foreach ([$s->owner, $s->bob] as $position => $actor) {
            $table = $s->send($table, $actor, TableOperation::Join, ['seat' => $position + 1, 'invite' => null]);
        }
        foreach ([$s->owner, $s->bob] as $actor) {
            $table = $s->send($table, $actor, TableOperation::Ready);
        }
        $table = $s->send($table, $s->owner, TableOperation::Start);
        self::assertSame(0, $table->sessionRevision);
        self::assertCount(2, $table->game->structured->toArray()['own_cards']);
        $before = [$s->store->capture(), $s->funds->capture()];
        try {
            $attempt = $s->send($table, $s->owner, TableOperation::Cancel);
            self::fail('A participating owner could interrupt a dealt hand: ' . $attempt->status->value);
        } catch (DomainException) {
            self::assertSame($before, [$s->store->capture(), $s->funds->capture()]);
        }
        self::assertNotContains('cancel', $table->actions);
        self::assertSame(TableStatus::Running, $s->store->find($table->id)->status());
        $table = $s->send($table, $s->owner, TableOperation::Act, [
            'session_id' => $table->sessionId, 'session_revision' => 0, 'action' => 'fold', 'arguments' => [],
        ]);
        $s->send($table, TableActor::system(), TableOperation::Settle);
        self::assertSame(19990, $s->funds->available[$s->owner->playerId]);
        self::assertSame(3010, $s->funds->available[$s->bob->playerId]);
        self::assertSame([], $s->funds->holds);
    }

    public static function manualDeals(): array
    {
        return [['holdem', 2], ['durak', 2], ['durak-transfer', 2], ['preferans-sochi', 3], ['preferans-leningrad', 3]];
    }

    public function testCustomGameWithoutRefundPolicyCannotCancelAnInitialPrivateDeal(): void
    {
        $factory = new TableRegistryFactory(['draft' => static fn (): DraftModule => new DraftModule()], ['draft' => []]);
        $s = new TableScenario(new TableRules($factory));
        $config = new TableConfig('draft', [2], new FundingTerms(TableMode::ScoreOnly), competitive: true);
        $table = $s->create(config: $config);
        foreach ([$s->owner, $s->bob] as $position => $actor) {
            $table = $s->send($table, $actor, TableOperation::Join, ['seat' => $position + 1, 'invite' => null]);
        }
        foreach ([$s->owner, $s->bob] as $actor) {
            $table = $s->send($table, $actor, TableOperation::Ready);
        }
        $table = $s->send($table, $s->owner, TableOperation::Start);
        self::assertSame(0, $table->sessionRevision);
        self::assertStringContainsString('p2 visible:', implode(' ', $table->game->lines));
        self::assertTrue($s->store->find($table->id)->match()->gameplayStarted());
        self::assertNotContains('cancel', $table->actions);
        $before = $s->store->capture();
        try {
            $s->send($table, $s->owner, TableOperation::Cancel);
            self::fail('The owner cancelled a match without a refund policy.');
        } catch (DomainException) {
            self::assertSame($before, $s->store->capture());
        }
    }

    public function testTrainerAllowsRefundOnlyBeforeDealingItsFirstCards(): void
    {
        $s = new TableScenario();
        $config = new TableConfig('trainer', [3], new FundingTerms(TableMode::ScoreOnly));
        $registry = $s->rules->registry($config);
        $game = $registry->start('trainer', GameSetup::numbered(3, ['hands' => 2]));
        self::assertTrue($registry->restore($game->snapshot())->canRefundOriginalContributions());
        $game->act(new GameCommand('p1', 'deal', 0));
        self::assertFalse($registry->restore($game->snapshot())->canRefundOriginalContributions());
        $game->act(new GameCommand('p2', 'finish', 1));
        $game->act(new GameCommand('p3', 'next', 2));
        self::assertFalse($registry->restore($game->snapshot())->canRefundOriginalContributions());
    }

    #[DataProvider('manualDeals')]
    public function testRefundBoundarySurvivesRestoreBeforeAndAfterPrivateDeal(string $profile, int $players): void
    {
        $s = new TableScenario();
        $funding = $profile === 'holdem' ? new FundingTerms(TableMode::Practice, 600) : new FundingTerms(TableMode::ScoreOnly);
        $registry = $s->rules->registry(new TableConfig($profile, [$players], $funding));
        $game = $registry->start($profile, GameSetup::numbered($players));
        self::assertTrue($registry->restore($game->snapshot())->canRefundOriginalContributions());
        DealScenario::finish($game);
        self::assertFalse($game->canRefundOriginalContributions());
        self::assertFalse($registry->restore($game->snapshot())->canRefundOriginalContributions());
    }
}
