<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Games\Preferans;

use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Game\GameRegistry;
use P5ych0\CardGames\Game\Session;
use P5ych0\CardGames\Game\Viewer;
use P5ych0\CardGames\Games\Preferans\PreferansScore;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PreferansScriptTest extends TestCase
{
    private const array STRONG = ['SA', 'SK', 'SQ', 'SJ', 'S+', 'S9', 'S8', 'S7', 'CA', 'CK'];
    private const array SECOND = ['C7', 'C8', 'C9', 'C+', 'CJ', 'CQ', 'D7', 'D8', 'D9', 'D+'];
    private const array THIRD = ['DJ', 'DQ', 'DK', 'DA', 'H9', 'H+', 'HJ', 'HQ', 'HK', 'HA'];
    private const array KITTY = ['H7', 'H8'];

    public static function tables(): array
    {
        return [[2, false], [2, true], [3, false], [3, true], [4, false], [4, true]];
    }

    #[DataProvider('tables')]
    public function testExactCutDealMovesTenTricksAndSettlement(int $players, bool $leningrad): void
    {
        $hands = $players === 2 ? [self::THIRD, self::STRONG, self::SECOND] : [self::STRONG, self::SECOND, self::THIRD];
        $registry = PreferansScenario::registry($leningrad, [PreferansScenario::order($hands, self::KITTY, 7)]);
        $game = $registry->start($leningrad ? 'preferans-leningrad' : 'preferans-sochi', GameSetup::numbered($players, ['hands' => 1]));
        PreferansScenario::deal($game, 7);
        self::assertSame(self::STRONG, PreferansScenario::codes($game, 'hand-p1'));
        self::assertSame(self::SECOND, PreferansScenario::codes($game, 'hand-p2'));
        self::assertSame(self::THIRD, PreferansScenario::codes($game, $players === 2 ? 'hand-@dummy' : 'hand-p3'));
        self::assertSame(self::KITTY, PreferansScenario::codes($game, 'kitty'));
        self::declareAndWhist($game, $players);
        $game = self::playTenTricks($game, $registry, $players);
        $s = PreferansScenario::state($game);
        self::assertTrue($game->view(new Viewer())->status->isTerminal());
        self::assertSame(10, $s['tricks']['p1']);
        self::assertSame(2, $s['ledger']['pool']['p1']);
        self::assertSame($players === 2 ? 8 : 4, $s['ledger']['mountain']['p2']);
        $totals = PreferansScore::totals($s['ledger'], 20, $leningrad);
        $expected = match ($players) {
            2 => $leningrad ? [240, -240] : [200, -200],
            3 => $leningrad ? [160, -80, -80] : [120, -60, -60],
            4 => $leningrad ? [200, -120, -120, 40] : [140, -100, -100, 60],
        };
        self::assertSame($expected, array_column($totals, 'numerator'));
        self::assertSame([], PreferansScenario::codes($game, 'trick'));
        self::assertCount(30, PreferansScenario::codes($game, 'won-p1'));
    }

    private static function declareAndWhist(Session $game, int $players): void
    {
        PreferansScenario::act($game, 'p1', 'bid', ['contract' => '6S']);
        PreferansScenario::act($game, 'p2', 'pass');
        if ($players !== 2) {
            PreferansScenario::act($game, 'p3', 'pass');
        }
        $discard = [];
        foreach ($game->view(new Viewer('p1'))->actions['declare']->input->fields['discard']->choices as $id => $label) {
            if (str_starts_with($label, 'H7 ') || str_starts_with($label, 'H8 ')) {
                $discard[] = $id;
            }
        }
        PreferansScenario::act($game, 'p1', 'declare', ['contract' => '6S', 'discard' => $discard]);
        PreferansScenario::act($game, 'p2', 'whist');
        if ($players !== 2) {
            PreferansScenario::act($game, 'p3', 'whist');
        }
    }

    private static function playTenTricks(Session $game, GameRegistry $registry, int $players): Session
    {
        $strong = $players === 2 ? ['S7', 'SA', 'SK', 'SQ', 'SJ', 'S+', 'S9', 'S8', 'CA', 'CK'] : self::STRONG;
        $second = $players === 2 ? ['D7', 'C7', 'C8', 'C9', 'C+', 'CJ', 'CQ', 'D8', 'D9', 'D+'] : self::SECOND;
        for ($trick = 0; $trick < 10; ++$trick) {
            $moves = $players === 2 && $trick === 0
                ? [['p2', self::THIRD[$trick]], ['p1', $strong[$trick]], ['p2', $second[$trick]]]
                : [['p1', $strong[$trick]], ['p2', $second[$trick]], [$players === 2 ? 'p2' : 'p3', self::THIRD[$trick]]];
            foreach ($moves as [$actor, $card]) {
                $game = $registry->restore($game->snapshot());
                self::assertSame($actor, PreferansScenario::state($game)['actor']);
                PreferansScenario::card($game, $actor, $card);
            }
            self::assertSame('p1', PreferansScenario::state($game)['log'][$trick]['winner']);
        }

        return $game;
    }

    public function testFourPlayerKittyCardsWinFirstTwoRaspasyTricksForDealer(): void
    {
        $kitty = ['SA', 'HA'];
        $hands = [
            ['S7', 'H7', 'S+', 'H+', 'C7', 'C8', 'C9', 'C+', 'D7', 'D8'],
            ['S8', 'H8', 'SJ', 'HJ', 'CJ', 'CQ', 'CK', 'CA', 'D9', 'D+'],
            ['S9', 'H9', 'SQ', 'HQ', 'SK', 'HK', 'DJ', 'DQ', 'DK', 'DA'],
        ];
        $registry = PreferansScenario::registry(orders: [PreferansScenario::order($hands, $kitty)]);
        $game = $registry->start('preferans-sochi', GameSetup::numbered(4, ['hands' => 1]));
        PreferansScenario::deal($game);
        foreach (['p1', 'p2', 'p3'] as $actor) {
            PreferansScenario::act($game, $actor, 'pass');
        }
        foreach ([['S7', 'S8', 'S9'], ['H7', 'H8', 'H9']] as $index => $cards) {
            self::assertSame([$kitty[$index]], PreferansScenario::codes($game, 'trick'));
            foreach ($cards as $seat => $card) {
                $game = $registry->restore($game->snapshot());
                PreferansScenario::card($game, 'p' . ($seat + 1), $card);
            }
            self::assertSame('p4', PreferansScenario::state($game)['log'][$index]['winner']);
        }
        self::assertSame('p1', PreferansScenario::state($game)['actor']);
        self::assertSame([], PreferansScenario::codes($game, 'kitty'));
        self::assertCount(8, PreferansScenario::codes($game, 'won-p4'));
        while (!$game->view(new Viewer())->status->isTerminal()) {
            $game = $registry->restore($game->snapshot());
            PreferansScenario::step($game, 'raspasy');
        }
        $s = PreferansScenario::state($game);
        self::assertSame(2, $s['tricks']['p4']);
        self::assertSame(2 - min($s['tricks']), $s['ledger']['mountain']['p4']);
        self::assertSame(10, array_sum($s['tricks']));
        self::assertSame(0, array_sum(array_column(PreferansScore::totals($s['ledger'], 20, false), 'numerator')));
    }
}
