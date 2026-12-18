<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Games\Holdem;

use InvalidArgumentException;
use P5ych0\CardGames\Game\GameCommand;
use P5ych0\CardGames\Tests\Support\DealScenario;
use P5ych0\CardGames\Game\GameRegistry;
use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Game\Viewer;
use P5ych0\CardGames\Games\Holdem\HoldemModule;
use P5ych0\CardGames\Runtime\RandomStream;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class HoldemTest extends TestCase
{
    public static function tables(): array
    {
        return [[2, false], [3, true], [9, true]];
    }

    #[DataProvider('tables')]
    public function testCompleteMatchesAndRestores(int $players, bool $aggressive): void
    {
        $registry = $this->registry();
        $game = $registry->start('holdem', GameSetup::numbered($players, ['hands' => 4, 'stack' => 80, 'ante' => 1]));
        DealScenario::finish($game);
        $physical = $game->snapshot()['state']['table']['deck']['physical_ids'];
        for ($step = 0; $step < 500 && !$game->view(new Viewer())->status->isTerminal(); ++$step) {
            $game = DealScenario::finish($registry->restore($game->snapshot()));
            $snapshot = $game->snapshot();
            $actor = $snapshot['state']['state']['actor'];
            $actions = $game->view(new Viewer($actor))->actions;
            $action = match (true) {
                isset($actions['next']) => 'next',
                $aggressive && isset($actions['all-in']) && $step % 7 === 2 => 'all-in',
                isset($actions['check']) => 'check',
                default => 'call',
            };
            $game->act(new GameCommand($actor, $action, $snapshot['revision']));
        }
        self::assertTrue($game->view(new Viewer())->status->isTerminal());
        self::assertSame($players * 80, array_sum($game->snapshot()['state']['state']['chips']));
        self::assertSame(0, $game->snapshot()['state']['state']['chips']['pot']);
        self::assertSame($physical, $game->snapshot()['state']['table']['deck']['physical_ids']);
    }

    public function testHeadsUpOrderBurnsAndPrivateHoleCards(): void
    {
        $game = $this->registry()->start('holdem', GameSetup::numbered(2, ['hands' => 1]));
        DealScenario::finish($game);
        self::assertSame('p1', $game->snapshot()['state']['state']['actor']);
        self::assertStringNotContainsString('Your hand:', implode(' ', $game->view(new Viewer())->lines));
        $game->act(new GameCommand('p1', 'call', $game->revision()));
        $game->act(new GameCommand('p2', 'check', $game->revision()));
        self::assertSame('flop', $game->snapshot()['state']['state']['street']);
        self::assertSame('p2', $game->snapshot()['state']['state']['actor']);
        self::assertCount(1, $game->snapshot()['state']['table']['deck']['discarded']);
        $game->act(new GameCommand('p2', 'all-in', $game->revision()));
        $game->act(new GameCommand('p1', 'call', $game->revision()));
        self::assertTrue($game->view(new Viewer())->status->isTerminal());
        self::assertCount(5, $game->snapshot()['state']['table']['zones']['board']);
        self::assertCount(3, $game->snapshot()['state']['table']['deck']['discarded']);
    }

    public function testFoldWinsWithoutExposingAnyHoleCards(): void
    {
        $game = $this->registry()->start('holdem', GameSetup::numbered(2, ['hands' => 1]));
        DealScenario::finish($game);
        $game->act(new GameCommand('p1', 'fold', $game->revision()));
        $lines = implode(' ', $game->view(new Viewer())->lines);
        self::assertStringNotContainsString(' shows ', $lines);
        self::assertStringNotContainsString('Your hand:', $lines);
        self::assertSame(1005, $game->snapshot()['state']['state']['chips']['player-p2']);
    }

    public function testModifiedSettlementIsRejected(): void
    {
        $registry = $this->registry();
        $game = $registry->start('holdem');
        DealScenario::finish($game);
        $game->act(new GameCommand('p1', 'fold', $game->revision()));
        $snapshot = $game->snapshot();
        ++$snapshot['state']['state']['history'][0]['awards']['p1'];
        $this->expectException(InvalidArgumentException::class);
        $registry->restore($snapshot);
    }

    private function registry(): GameRegistry
    {
        return new GameRegistry([new HoldemModule()], randomFactory: static fn (): RandomStream => RandomStream::seeded('holdem-match'));
    }
}
