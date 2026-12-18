<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Games\Preferans;

use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Game\Viewer;
use P5ych0\CardGames\Games\Preferans\PreferansScore;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PreferansPlayersTest extends TestCase
{
    public static function tables(): array
    {
        $cases = [];
        foreach ([false, true] as $leningrad) {
            foreach ([2, 4] as $players) {
                foreach (['contract', 'misere', 'raspasy', 'half', 'unopposed'] as $mode) {
                    $cases[] = [$leningrad, $players, $mode];
                }
            }
        }

        return $cases;
    }

    #[DataProvider('tables')]
    public function testCompleteRotatingMatchesRestoreEveryCommand(bool $leningrad, int $players, string $mode): void
    {
        $registry = PreferansScenario::registry($leningrad);
        $game = $registry->start($leningrad ? 'preferans-leningrad' : 'preferans-sochi', GameSetup::numbered($players, ['hands' => $players]));
        $physical = $game->snapshot()['state']['table']['deck']['physical_ids'];
        $dealers = [];
        for ($step = 0; $step < 250 && !$game->view(new Viewer())->status->isTerminal(); ++$step) {
            $before = $game->snapshot();
            $game = $registry->restore($before);
            self::assertSame($before, $game->snapshot());
            $s = PreferansScenario::state($game);
            if ($s['phase'] === 'cut') {
                $dealers[] = $s['dealer'];
            }
            if ($players === 4 && !in_array($s['phase'], ['shuffle', 'cut', 'deal', 'between', 'dealer-offer'], true)) {
                self::assertSame([], $game->view(new Viewer($s['dealer']))->actions);
                self::assertSame([], PreferansScenario::codes($game, 'hand-' . $s['dealer']));
            }
            PreferansScenario::step($game, $mode);
        }
        self::assertTrue($game->view(new Viewer())->status->isTerminal());
        self::assertSame($players === 2 ? ['p2', 'p1'] : ['p4', 'p1', 'p2', 'p3'], $dealers);
        $s = PreferansScenario::state($game);
        self::assertCount($players, $s['history']);
        self::assertSame($physical, $game->snapshot()['state']['table']['deck']['physical_ids']);
        self::assertSame(0, array_sum(array_column(PreferansScore::totals($s['ledger'], 20, $leningrad), 'numerator')));
        self::assertCount($players, $s['ledger']['pool']);
    }

    public function testTwoPlayerDummyIsPrivateUntilOpenDefenceAndNeverAnActor(): void
    {
        $game = PreferansScenario::registry()->start('preferans-sochi', GameSetup::numbered(2, ['hands' => 1]));
        PreferansScenario::deal($game);
        $dummy = PreferansScenario::codes($game, 'hand-@dummy');
        self::assertStringNotContainsString($dummy[0], implode(' ', $game->view(new Viewer('p1'))->lines));
        while (PreferansScenario::state($game)['phase'] !== 'play') {
            PreferansScenario::step($game, 'contract');
        }
        self::assertSame('@dummy', PreferansScenario::state($game)['turn']);
        self::assertSame('p2', PreferansScenario::state($game)['actor']);
        self::assertSame([], $game->view(new Viewer('p1'))->actions);
        self::assertStringContainsString($dummy[0], implode(' ', $game->view(new Viewer('p1'))->lines));
    }

    public function testTwoPlayerRaspasyKeepsDummyAndKittyClosed(): void
    {
        $game = PreferansScenario::registry()->start('preferans-sochi', GameSetup::numbered(2, ['hands' => 1]));
        PreferansScenario::deal($game);
        PreferansScenario::act($game, 'p1', 'pass');
        PreferansScenario::act($game, 'p2', 'pass');
        self::assertSame('p1', PreferansScenario::state($game)['turn']);
        $hidden = [...PreferansScenario::codes($game, 'hand-@dummy'), ...PreferansScenario::codes($game, 'kitty')];
        for ($step = 0; $step < 20; ++$step) {
            foreach ($hidden as $card) {
                self::assertStringNotContainsString($card, implode(' ', $game->view(new Viewer('p1'))->lines));
            }
            PreferansScenario::step($game, 'raspasy');
        }
        self::assertTrue($game->view(new Viewer())->status->isTerminal());
        self::assertCount(10, PreferansScenario::codes($game, 'hand-@dummy'));
        self::assertCount(2, PreferansScenario::codes($game, 'kitty'));
        self::assertSame(0, PreferansScenario::state($game)['tricks']['@dummy']);
    }

    public function testEarlySettlementNeedsEveryRealParticipantIncludingSittingDealer(): void
    {
        foreach ([2, 4] as $players) {
            $game = PreferansScenario::registry()->start('preferans-sochi', GameSetup::numbered($players));
            while (PreferansScenario::state($game)['phase'] !== 'between') {
                PreferansScenario::step($game);
            }
            for ($id = 1; $id < $players; ++$id) {
                PreferansScenario::act($game, 'p' . $id, 'end');
                self::assertFalse($game->view(new Viewer())->status->isTerminal());
            }
            PreferansScenario::act($game, 'p' . $players, 'end');
            self::assertTrue($game->view(new Viewer())->status->isTerminal());
        }
    }
}
