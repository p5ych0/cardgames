<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Games\Preferans;

use InvalidArgumentException;
use P5ych0\CardDeck\Shufflers\ShuffleStrategy;
use P5ych0\CardGames\Game\GameRegistry;
use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Game\Viewer;
use P5ych0\CardGames\Games\Preferans\PreferansModule;
use P5ych0\CardGames\Runtime\OrderedShuffle;
use P5ych0\CardGames\Runtime\RandomStream;
use P5ych0\CardGames\Tests\Fixtures\ReverseShuffle;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PreferansCheckpointTest extends TestCase
{
    public static function corruptions(): array
    {
        return [['dealer'], ['cutter'], ['cut'], ['open'], ['partition'], ['order'], ['dummy'], ['inactive-whist']];
    }

    #[DataProvider('corruptions')]
    public function testRejectsForgedPositionsDistributionAndHiddenHandExposure(string $change): void
    {
        $registry = PreferansScenario::registry();
        $game = $registry->start('preferans-sochi', GameSetup::numbered($change === 'dummy' ? 2 : 4));
        if (in_array($change, ['open', 'partition', 'order', 'dummy', 'inactive-whist'], true)) {
            PreferansScenario::deal($game);
        }
        PreferansScenario::shuffle($game);
        $snapshot = $game->snapshot();
        $snapshot = self::corrupt($snapshot, $change);
        $this->expectException(InvalidArgumentException::class);
        $registry->restore($snapshot);
    }

    private static function corrupt(array $snapshot, string $change): array
    {
        $s = &$snapshot['state']['state'];
        $zones = &$snapshot['state']['table']['zones'];
        switch ($change) {
            case 'dealer':
                $s['dealer'] = 'p1';
                break;
            case 'cutter':
                $s['actor'] = 'p4';
                break;
            case 'cut':
                $s['cut'] = 4;
                break;
            case 'open':
                $s['open'] = true;
                break;
            case 'partition':
                [$zones['hand-p1'][0], $zones['hand-p2'][0]] = [$zones['hand-p2'][0], $zones['hand-p1'][0]];
                break;
            case 'order':
                [$s['deal_order'][0], $s['deal_order'][2]] = [$s['deal_order'][2], $s['deal_order'][0]];
                break;
            case 'dummy':
                $s['actor'] = '@dummy';
                break;
            case 'inactive-whist':
                $s['whists']['p4'] = 'whist';
                break;
        }

        return $snapshot;
    }

    public function testFactoryCanChooseDifferentStrategiesAndIsNeverCalledByViewsOrRestore(): void
    {
        $calls = [];
        $factory = static function (int $hand, RandomStream $random) use (&$calls): ShuffleStrategy {
            $calls[] = $hand;

            return $hand === 1 ? new OrderedShuffle(range(31, 0)) : new ReverseShuffle();
        };
        $registry = new GameRegistry([new PreferansModule(shuffleFactory: $factory)]);
        $game = $registry->start('preferans-sochi');
        self::assertSame(range(0, 31), $game->snapshot()['state']['table']['deck']['stock']);
        while (PreferansScenario::state($game)['phase'] !== 'between') {
            $game = $registry->restore($game->snapshot());
            $game->view(new Viewer());
            PreferansScenario::step($game);
        }
        self::assertSame([1], $calls);
        PreferansScenario::act($game, 'p1', 'next');
        self::assertSame([1], $calls);
        PreferansScenario::shuffle($game);
        self::assertSame([1, 2], $calls);
        self::assertSame(range(31, 0), $game->snapshot()['state']['table']['deck']['stock']);
        $registry->restore($game->snapshot())->view(new Viewer('p1'));
        self::assertSame([1, 2], $calls);
    }
}
