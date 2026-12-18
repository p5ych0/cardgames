<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Games\Preferans;

use InvalidArgumentException;
use P5ych0\CardGames\Game\GameRegistry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DefenceAuditTest extends TestCase
{
    public static function profiles(): array
    {
        return [[false, 'preferans-sochi'], [true, 'preferans-leningrad']];
    }

    #[DataProvider('profiles')]
    public function testBothProfilesRejectEarlyExposureAndHistoricalCutChanges(bool $leningrad, string $id): void
    {
        $registry = PreferansScenario::registry($leningrad);
        $game = $registry->start($id);
        PreferansScenario::deal($game);
        for ($step = 0; $step < 4; ++$step) {
            PreferansScenario::step($game);
        }
        $before = $game->snapshot();
        self::assertSame('whist', PreferansScenario::state($game)['phase']);
        $bad = $before;
        $bad['state']['state']['open'] = true;
        $this->reject($registry, $bad);
        $copy = $registry->restore($before);
        PreferansScenario::step($game);
        PreferansScenario::step($copy);
        self::assertSame($game->snapshot(), $copy->snapshot());
        while (PreferansScenario::state($game)['phase'] !== 'between') {
            PreferansScenario::step($game);
        }
        PreferansScenario::step($game);
        $before = $game->snapshot();
        $bad = $before;
        $bad['state']['state']['history'][0]['cut'] = 5;
        $this->reject($registry, $bad);
        self::assertSame($before, $registry->restore($before)->snapshot());
    }

    private function reject(GameRegistry $registry, array $snapshot): void
    {
        try {
            $registry->restore($snapshot);
            self::fail('Inconsistent defence or deal accepted.');
        } catch (InvalidArgumentException) {
            return;
        }
    }
}
