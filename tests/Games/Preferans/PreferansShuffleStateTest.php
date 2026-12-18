<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Games\Preferans;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PreferansShuffleStateTest extends TestCase
{
    public static function forgedChoices(): array
    {
        return [
            ['before', ['shuffle_type' => 'uniform']],
            ['before', ['shuffle_choices' => ['p1' => '', 'p2' => '', 'p3' => 'uniform']]],
            ['cut', ['shuffle_type' => 'unknown']],
            ['cut', ['shuffle_type' => 'riffle']],
            ['cut', ['shuffle_choices' => ['p1' => 'uniform', 'p2' => '', 'p3' => 'uniform']]],
            ['cut', ['shuffle_choices' => ['p1' => '', 'p2' => '']]],
            ['cut', ['shuffle_choices' => ['p1' => '', 'p2' => '', 'p3' => 1]]],
            ['next', ['shuffle_type' => 'uniform']],
            ['next', ['shuffle_choices' => ['p1' => '', 'p2' => '', 'p3' => 'riffle']]],
        ];
    }

    #[DataProvider('forgedChoices')]
    public function testRejectsForgedSelectionsAndPreferences(string $phase, array $changes): void
    {
        $registry = PreferansScenario::registry();
        $game = $registry->start('preferans-sochi');
        if ($phase !== 'before') {
            PreferansScenario::shuffle($game);
        }
        if ($phase === 'next') {
            while (PreferansScenario::state($game)['phase'] !== 'between') {
                PreferansScenario::step($game);
            }
            PreferansScenario::act($game, 'p1', 'next');
        }
        $snapshot = $game->snapshot();
        $snapshot['state']['state'] = array_replace($snapshot['state']['state'], $changes);
        $this->expectException(InvalidArgumentException::class);
        $registry->restore($snapshot);
    }

    public function testHistoryCannotClaimAnUnregisteredShuffle(): void
    {
        $registry = PreferansScenario::registry();
        $game = $registry->start('preferans-sochi');
        while (PreferansScenario::state($game)['phase'] !== 'between') {
            PreferansScenario::step($game);
        }
        PreferansScenario::act($game, 'p1', 'next');
        $snapshot = $game->snapshot();
        $snapshot['state']['state']['history'][0]['shuffle_type'] = 'unknown';
        $this->expectException(InvalidArgumentException::class);
        $registry->restore($snapshot);
    }
}
