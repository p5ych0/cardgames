<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Games;

use P5ych0\CardGames\Components\Dealer;
use P5ych0\CardGames\Game\GameCommand;
use P5ych0\CardGames\Game\GameRegistry;
use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Game\Session;
use P5ych0\CardGames\Game\Viewer;
use P5ych0\CardGames\Games\Holdem\HoldemModule;
use P5ych0\CardGames\Games\TwentyOne\TwentyOneModule;
use P5ych0\CardGames\Tests\Support\DealScenario;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DealerReplacementTest extends TestCase
{
    public static function holdemModes(): array
    {
        return [['players', true], ['players', false], ['house', true], ['house', false]];
    }

    #[DataProvider('holdemModes')]
    public function testMovingButtonDoesNotReplaceTheAutomaticDealer(string $mode, bool $cut): void
    {
        $registry = new GameRegistry([new HoldemModule()]);
        $game = $registry->start('holdem', GameSetup::numbered(
            2,
            ['dealer' => $mode, 'cut' => $cut, 'shuffle' => 'hindu', 'hands' => 4]
        ));
        for ($hand = 0; $hand < 4; ++$hand) {
            $button = $hand % 2 === 0 ? 'p1' : 'p2';
            $other = $button === 'p1' ? 'p2' : 'p1';
            $round = $game->snapshot()['state']['dealer']['rounds'][$hand];
            self::assertSame($button, $game->snapshot()['state']['state']['button']);
            self::assertSame($mode === 'house' ? Dealer::HOUSE : $button, $round['seat']);
            self::assertSame($cut ? $other : null, $round['cutter']);
            $game = $registry->restore($game->snapshot());
            DealScenario::finish($game);
            self::assertSame($mode === 'house' ? 'hindu' : 'uniform', $game->snapshot()['state']['dealer']['rounds'][$hand]['shuffle']);
            self::act($game, $button, 'fold');
            if ($hand < 3) {
                self::act($game, 'p1', 'next');
            }
        }
        self::assertTrue($game->view(new Viewer())->status->isTerminal());
    }

    public static function bankingModes(): array
    {
        return [[true], [false]];
    }

    #[DataProvider('bankingModes')]
    public function testBankerRotationRetainsEachPlayersShuffleAndCanBeDisabled(bool $rotate): void
    {
        $registry = new GameRegistry([new TwentyOneModule()]);
        $game = $registry->start('ochko', GameSetup::numbered(3, ['hands' => 4, 'rotate-bank' => $rotate]));
        for ($hand = 0; $hand < 4; ++$hand) {
            $banker = $rotate ? 'p' . ($hand % 3 + 1) : 'p1';
            self::assertSame($banker, $game->snapshot()['state']['dealer']['rounds'][$hand]['seat']);
            $actions = $game->view(new Viewer($banker))->actions;
            $keep = isset($actions['keep-shuffle']);
            self::assertSame($rotate ? $hand >= 3 : $hand > 0, $keep);
            self::act($game, $banker, $keep ? 'keep-shuffle' : 'shuffle', $keep ? [] : ['type' => 'riffle']);
            $game = $registry->restore($game->snapshot());
            DealScenario::finish($game);
            while ($game->snapshot()['state']['state']['phase'] === 'betting') {
                self::act($game, $game->snapshot()['state']['state']['actor'], 'sit-out');
            }
            if ($hand < 3) {
                self::act($game, 'p1', 'next');
            }
        }
        self::assertTrue($game->view(new Viewer())->status->isTerminal());
        self::assertSame('riffle', $game->snapshot()['state']['dealer']['choices']['p1']);
    }

    public function testHouseOffersTheCutToSuccessivePlayersAtNewShoeBoundaries(): void
    {
        $registry = new GameRegistry([new TwentyOneModule(true)]);
        $game = $registry->start('blackjack', GameSetup::numbered(2, ['hands' => 3, 'shuffle' => 'overhand', 'continuous-shoe' => false]));
        for ($hand = 0; $hand < 3; ++$hand) {
            $snapshot = $game->snapshot();
            self::assertSame('cut', $snapshot['state']['state']['phase']);
            self::assertSame('p' . ($hand % 2 + 1), $snapshot['state']['state']['actor']);
            self::assertSame(Dealer::HOUSE, $snapshot['state']['dealer']['rounds'][$hand]['seat']);
            DealScenario::finish($game);
            while ($game->snapshot()['state']['state']['phase'] === 'betting') {
                self::act($game, $game->snapshot()['state']['state']['actor'], 'sit-out');
            }
            if ($hand < 2) {
                self::act($game, 'p1', 'next');
                $game = $registry->restore($game->snapshot());
            }
        }
    }

    private static function act(Session $game, string $actor, string $action, array $arguments = []): void
    {
        $game->act(new GameCommand($actor, $action, $game->revision(), $arguments));
    }
}
