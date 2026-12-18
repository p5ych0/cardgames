<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Games\Holdem;

use DomainException;
use P5ych0\CardGames\Components\ChipLedger;
use P5ych0\CardGames\Games\Common\Seats;
use P5ych0\CardGames\Games\Holdem\Betting;
use P5ych0\CardGames\Games\Holdem\PokerHand;
use P5ych0\CardGames\Games\Holdem\Pots;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PokerMathTest extends TestCase
{
    public static function hands(): array
    {
        return [
            ['SA SK SQ SJ S+', [8, 14, 0, 0, 0, 0]],
            ['SA H2 D3 C4 S5 DK', [4, 5, 0, 0, 0, 0]],
            ['SA SK SQ SJ S+ D2 C3', [8, 14, 0, 0, 0, 0]],
            ['SA HA DA CA SK D2 C3', [7, 14, 13, 0, 0, 0]],
            ['SA HA DA SK HK DK C3', [6, 14, 13, 0, 0, 0]],
            ['SA SJ S9 S7 S5 S3 S2', [5, 14, 11, 9, 7, 5]],
            ['SA H2 D3 C4 S5 D9 CK', [4, 5, 0, 0, 0, 0]],
            ['SA HA DA SK HQ D9 C3', [3, 14, 13, 12, 0, 0]],
            ['SA HA SK HK SQ DQ C3', [2, 14, 13, 12, 0, 0]],
            ['SA HA SK HQ S9 D8 C3', [1, 14, 13, 12, 9, 0]],
            ['SA HK SQ C9 S8 D7 C3', [0, 14, 13, 12, 9, 8]],
        ];
    }

    #[DataProvider('hands')]
    public function testBestFiveOfSeven(string $cards, array $expected): void
    {
        self::assertSame($expected, PokerHand::best(explode(' ', $cards)));
    }

    public function testSidePotsAndFoldedContributions(): void
    {
        $settled = Pots::settle(
            ['a' => 100, 'b' => 200, 'c' => 400, 'd' => 400],
            ['a' => [8, 10, 0, 0, 0, 0], 'b' => [7, 9, 2, 0, 0, 0], 'c' => [6, 8, 7, 0, 0, 0]],
            ['a', 'b', 'c', 'd']
        );
        self::assertSame(['a' => 400, 'b' => 300, 'c' => 400, 'd' => 0], $settled['awards']);
        self::assertSame([400, 300, 400], array_column($settled['pots'], 'amount'));
    }

    public function testOddChipAndUncalledReturn(): void
    {
        $same = [4, 10, 0, 0, 0, 0];
        $settled = Pots::settle(['a' => 3, 'b' => 3, 'c' => 5], ['a' => $same, 'b' => $same, 'c' => [0, 10, 9, 8, 6, 2]], ['b', 'c', 'a']);
        self::assertSame(5, $settled['awards']['b']);
        self::assertSame(4, $settled['awards']['a']);
        self::assertSame(2, $settled['awards']['c']);
        self::assertTrue($settled['pots'][1]['refund']);
    }

    public function testCumulativeShortAllInsReopenOnlyEligiblePlayers(): void
    {
        $ids = ['a', 'b', 'c', 'd', 'e'];
        $chips = new ChipLedger(['pot' => 0, 'player-a' => 1000, 'player-b' => 125, 'player-c' => 1000, 'player-d' => 200, 'player-e' => 1000]);
        $round = Betting::initial($ids, 100, false);
        $contributions = array_fill_keys($ids, 0);
        Betting::raise($round, $contributions, $chips, 'a', 100);
        Betting::raise($round, $contributions, $chips, 'b', 125);
        Betting::call($round, $contributions, $chips, 'c');
        Betting::raise($round, $contributions, $chips, 'd', 200);
        Betting::call($round, $contributions, $chips, 'e');
        self::assertTrue(Betting::canRaise($round, 'a'));
        self::assertFalse(Betting::canRaise($round, 'c'));
        self::assertSame(300, Betting::minimum($round));
        $before = [$round, $contributions, $chips->snapshot()];
        try {
            Betting::raise($round, $contributions, $chips, 'c', 300);
            self::fail('A caller facing only 75 more cannot reopen a 100 raise.');
        } catch (DomainException) {
            self::assertSame($before, [$round, $contributions, $chips->snapshot()]);
        }
    }

    public function testAPlayerWhoCheckedMayRaiseAShortOpeningAllIn(): void
    {
        $ids = ['a', 'b', 'c'];
        $chips = new ChipLedger(['pot' => 0, Seats::wallet('a') => 1000, Seats::wallet('b') => 20, Seats::wallet('c') => 1000]);
        $round = Betting::initial($ids, 100, false);
        $contributions = array_fill_keys($ids, 0);
        Betting::call($round, $contributions, $chips, 'a');
        Betting::raise($round, $contributions, $chips, 'b', 20);
        Betting::call($round, $contributions, $chips, 'c');
        self::assertTrue(Betting::canRaise($round, 'a'));
        self::assertSame(120, Betting::minimum($round));
    }
    public function testContestedPotWithoutALiveEligibleHandIsRejected(): void
    {
        $this->expectException(DomainException::class);
        Pots::settle(['a' => 0, 'b' => 10, 'c' => 10], ['a' => [0, 14, 10, 9, 8, 7]], ['a', 'b', 'c']);
    }

}
