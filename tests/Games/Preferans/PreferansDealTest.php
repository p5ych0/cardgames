<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Games\Preferans;

use DomainException;
use InvalidArgumentException;
use P5ych0\CardDeck\Shufflers\ShuffleStrategy;
use P5ych0\CardGames\Game\GameRegistry;
use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Game\Session;
use P5ych0\CardGames\Game\Viewer;
use P5ych0\CardGames\Games\Preferans\PreferansModule;
use P5ych0\CardGames\Runtime\OrderedShuffle;
use P5ych0\CardGames\Runtime\RandomStream;
use P5ych0\CardGames\Storage\JsonSessionStore;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class PreferansDealTest extends TestCase
{
    public function testOnlyPreviousSeatCutsOnlyDealerDealsAndNeitherActionCanRepeat(): void
    {
        foreach ([2, 3, 4] as $players) {
            $game = PreferansScenario::registry(orders: [range(0, 31)])->start('preferans-sochi', GameSetup::numbered($players));
            $before = $game->snapshot();
            $dealer = 'p' . $players;
            $cutter = 'p' . ($players - 1);
            foreach ([[$dealer, 'deal', []], [$dealer, 'cut', ['count' => 4]], [$cutter, 'cut', ['count' => 3]],
                [$cutter, 'cut', ['count' => 29]]] as [$actor, $action, $arguments]) {
                try {
                    PreferansScenario::act($game, $actor, $action, $arguments);
                    self::fail('Invalid cut/deal must fail.');
                } catch (DomainException|InvalidArgumentException) {
                    self::assertSame($before, $game->snapshot());
                }
            }
            self::assertSame([], $game->view(new Viewer())->actions);
            PreferansScenario::act($game, $cutter, 'cut', ['count' => 4]);
            self::assertSame($before['random'], $game->snapshot()['random']);
            self::assertSame([], $game->view(new Viewer($cutter))->actions);
            self::assertSame(['deal'], array_keys($game->view(new Viewer($dealer))->actions));
            self::assertSame(array_reverse([...range(4, 31), 0, 1, 2, 3]), $game->snapshot()['state']['table']['deck']['stock']);
            PreferansScenario::act($game, $dealer, 'deal');
            $dealt = $game->snapshot();
            try {
                PreferansScenario::act($game, $dealer, 'deal');
                self::fail('A second deal must fail.');
            } catch (DomainException) {
                self::assertSame($dealt, $game->snapshot());
            }
        }
    }

    public function testExactPacketPositionsAndDifferentNextShuffleSurviveFileCheckpoints(): void
    {
        $orders = [range(0, 31), range(31, 0)];
        $registry = PreferansScenario::registry(orders: $orders);
        $directory = sys_get_temp_dir() . '/preferans-deal-' . bin2hex(random_bytes(8));
        mkdir($directory, 0700);
        try {
            $store = new JsonSessionStore($directory, $registry);
            $store->create('table', $registry->start('preferans-sochi', GameSetup::numbered(4, ['hands' => 2])));
            $store->update('table', static function (Session $g): void {
                PreferansScenario::act($g, 'p3', 'cut', ['count' => 4]);
            });
            $store = new JsonSessionStore($directory, PreferansScenario::registry(orders: $orders));
            self::assertSame('deal', PreferansScenario::state($store->load('table'))['phase']);
            $game = $store->update('table', static function (Session $g): void {
                PreferansScenario::act($g, 'p4', 'deal');
            });
            $zones = $game->snapshot()['state']['table']['zones'];
            self::assertSame([4, 5, 12, 13, 18, 19, 24, 25, 30, 31], $zones['hand-p1']);
            self::assertSame([6, 7, 14, 15, 20, 21, 26, 27, 0, 1], $zones['hand-p2']);
            self::assertSame([8, 9, 16, 17, 22, 23, 28, 29, 2, 3], $zones['hand-p3']);
            self::assertSame([10, 11], $zones['kitty']);
            self::assertSame([], $zones['hand-p4']);
            while (PreferansScenario::state($game)['phase'] !== 'between') {
                $game = $store->update('table', static function (Session $g): void {
                PreferansScenario::step($g);
            });
            }
            $game = $store->update('table', static function (Session $g): void {
                PreferansScenario::act($g, 'p2', 'next');
            });
            self::assertSame('p1', PreferansScenario::state($game)['dealer']);
            self::assertSame('p4', PreferansScenario::state($game)['actor']);
            self::assertSame(range(0, 31), $game->snapshot()['state']['table']['deck']['stock']);
            $store = new JsonSessionStore($directory, PreferansScenario::registry(orders: $orders));
            $game = $store->update('table', static function (Session $g): void {
                PreferansScenario::deal($g, 28);
            });
            $zones = $game->snapshot()['state']['table']['zones'];
            self::assertSame([3, 2, 27, 26, 21, 20, 15, 14, 9, 8], $zones['hand-p2']);
            self::assertSame([29, 28], $zones['kitty']);
            self::assertSame([], $zones['hand-p1']);
            self::assertSame($game->snapshot(), $store->load('table')->snapshot());
        } finally {
            foreach (['table.json', '.table.lock'] as $name) {
                if (file_exists($directory . '/' . $name)) {
                    unlink($directory . '/' . $name);
                }
            }
            rmdir($directory);
        }
    }

    public function testFailingNextShufflerRollsBackCardsHistoryAndRandomness(): void
    {
        $factory = static function (int $hand, RandomStream $random): ShuffleStrategy {
            if ($hand === 1) {
                return new OrderedShuffle(range(0, 31));
            }
            $random->integer(0, 100);

            throw new RuntimeException('Scripted second-hand failure.');
        };
        $game = (new GameRegistry([new PreferansModule(shuffleFactory: $factory)]))->start('preferans-sochi');
        while (PreferansScenario::state($game)['phase'] !== 'between') {
            PreferansScenario::step($game);
        }
        $before = $game->snapshot();
        try {
            PreferansScenario::act($game, 'p1', 'next');
            self::fail('The second shuffle must fail.');
        } catch (RuntimeException $error) {
            self::assertSame('Scripted second-hand failure.', $error->getMessage());
            self::assertSame($before, $game->snapshot());
        }
    }
}
