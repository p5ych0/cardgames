<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Games\Holdem;

use P5ych0\CardGames\Game\ChipBalance;
use P5ych0\CardGames\Game\GameCommand;
use P5ych0\CardGames\Game\GameRegistry;
use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Game\InitialStacks;
use P5ych0\CardGames\Game\Viewer;
use P5ych0\CardGames\Games\Holdem\HoldemModule;
use P5ych0\CardGames\Tests\Support\DealScenario;
use PHPUnit\Framework\TestCase;

final class IndividualStacksTest extends TestCase
{
    public function testThreeUnequalAllInsConserveMainSideAndUncalledPotsAcrossRotation(): void
    {
        $s = new AllocationScenario('SK SQ SA HK HQ HA C2 H2 D3 C7 C3 H8 C4 D9');
        $game = $s->start(['p1' => 400, 'p2' => 750, 'p3' => 1000]);
        $s->act($game, 'p1', 'call');
        foreach (['p2', 'p3', 'p1'] as $actor) {
            $s->act($game, $actor, 'all-in');
        }
        $state = $game->snapshot()['state']['state'];
        self::assertSame([1200, 700, 250], array_column($state['history'][0]['pots'], 'amount'));
        self::assertTrue($state['history'][0]['pots'][2]['refund']);
        self::assertSame(['pot' => 0, 'player-p1' => 1200, 'player-p2' => 700, 'player-p3' => 250], $state['chips']);
        $s->act($game, 'p1', 'next');
        self::assertSame('p2', $game->snapshot()['state']['state']['button']);
        self::assertSame(['p1', 'p2', 'p3'], $game->snapshot()['state']['state']['active']);
        self::assertSame(['p1' => 400, 'p2' => 750, 'p3' => 1000], $game->setup->initialStacks->amounts);
    }

    public function testShortAllInCallAndLaterBetRetainAnUncommittedRemainder(): void
    {
        $s = new AllocationScenario('SK SQ SA HK HQ HA C2 H2 D3 C7 C3 H8 C4 D9');
        $game = $s->start(['p1' => 400, 'p2' => 750, 'p3' => 1000]);
        $s->act($game, 'p1', 'raise', ['total' => 300]);
        $s->act($game, 'p2', 'raise', ['total' => 650]);
        $s->act($game, 'p3', 'call');
        $s->act($game, 'p1', 'all-in');
        $s->act($game, 'p2', 'all-in');
        $s->act($game, 'p3', 'call');
        $record = $game->snapshot()['state']['state']['history'][0];
        self::assertSame(['p1' => 400, 'p2' => 750, 'p3' => 750], $record['contributions']);
        self::assertSame([1200, 700], array_column($record['pots'], 'amount'));
        self::assertSame(250, $game->view(new Viewer())->structured->toArray()['stacks']['p3']);
    }

    public function testFourInitialStacksProduceTwoSidePotsAndOneRefund(): void
    {
        $s = new AllocationScenario('SK SQ SJ SA HK HQ HJ HA C2 H2 D3 C7 C3 H8 C4 D9');
        $game = $s->start(['p1' => 400, 'p2' => 600, 'p3' => 750, 'p4' => 1000]);
        foreach (['p4', 'p1', 'p2', 'p3'] as $actor) {
            $s->act($game, $actor, 'all-in');
        }
        $state = $game->snapshot()['state']['state'];
        self::assertSame([1600, 600, 300, 250], array_column($state['history'][0]['pots'], 'amount'));
        self::assertSame([0, 1600, 600, 300, 250], array_values($state['chips']));
    }

    public function testSharedBoardTieReturnsEachContributionAndSharesNetRank(): void
    {
        $s = new AllocationScenario('H2 H3 H4 D2 D3 D4 C2 S+ SJ SQ C3 SK C4 SA');
        $game = $s->start(['p1' => 400, 'p2' => 750, 'p3' => 1000], ['hands' => 1]);
        $s->act($game, 'p1', 'call');
        foreach (['p2', 'p3', 'p1'] as $actor) {
            $s->act($game, $actor, 'all-in');
        }
        $view = $game->view(new Viewer());
        self::assertSame(['p1' => 0, 'p2' => 0, 'p3' => 0], $view->structured->toArray()['net']);
        self::assertSame([['p1', 'p2', 'p3']], $view->result->ranking);
        self::assertSame(2150, array_sum($view->structured->toArray()['stacks']));
    }

    public function testZeroFinalStacksEndTheMatchAndStillAppearInSettlement(): void
    {
        $s = new AllocationScenario('SK SA SQ HK HA HQ C2 H2 D3 C7 C3 H8 C4 D9');
        $game = $s->start(['p1' => 400, 'p2' => 750, 'p3' => 1000]);
        $s->act($game, 'p1', 'call');
        foreach (['p2', 'p3', 'p1'] as $actor) {
            $s->act($game, $actor, 'all-in');
        }
        self::assertTrue($game->view(new Viewer())->status->isTerminal());
        $settlement = $game->settlement();
        self::assertSame([0, 0, 2150], array_map(static fn (ChipBalance $balance): int => $balance->remaining, array_values($settlement->players)));
        self::assertSame([400, 750, 1000], array_map(static fn (ChipBalance $balance): int => $balance->initial, array_values($settlement->players)));
    }

    public function testNetWinnerCanHaveFewerFinalChipsThanTheLoser(): void
    {
        $s = new AllocationScenario();
        $game = $s->start(['p1' => 400, 'p2' => 1000], ['hands' => 1]);
        $s->act($game, 'p1', 'raise', ['total' => 200]);
        $s->act($game, 'p2', 'fold');
        $view = $game->view(new Viewer());
        self::assertSame(['p1' => 410, 'p2' => 990], $view->structured->toArray()['stacks']);
        self::assertSame([['p1'], ['p2']], $view->result->ranking);
        self::assertSame(['p1' => 200, 'p2' => 0, 'p3' => -200],
            (new InitialStacks(['p1' => 400, 'p2' => 750, 'p3' => 1000]))->net(['p1' => 600, 'p2' => 750, 'p3' => 800]));
    }

    public function testPlayerDealingAndPendingCutRestorePreserveIndividualStacks(): void
    {
        $registry = new GameRegistry([new HoldemModule()]);
        $game = $registry->start('holdem', GameSetup::numbered(3, [], new InitialStacks(['p1' => 400, 'p2' => 750, 'p3' => 1000])));
        $game->act(new GameCommand('p1', 'shuffle', $game->revision(), ['type' => 'uniform']));
        $saved = $game->snapshot();
        self::assertSame('cut', $saved['state']['state']['phase']);
        self::assertSame($saved, $registry->restore($saved)->snapshot());
        DealScenario::finish($game);
        self::assertSame(2150, array_sum($game->snapshot()['state']['state']['chips']));
    }
}
