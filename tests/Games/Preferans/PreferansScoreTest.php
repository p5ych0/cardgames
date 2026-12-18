<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Games\Preferans;

use P5ych0\CardGames\Games\Preferans\PreferansScore;
use PHPUnit\Framework\TestCase;

final class PreferansScoreTest extends TestCase
{
    private const array IDS = ['a', 'b', 'c'];
    private const array OPTIONS = ['pool' => 20, 'raspasy-limit' => 3, 'raspasy-progression' => 'arithmetic',
        'amnesty' => true, 'gentleman' => false, 'responsibility' => 'full'];

    public function testSuccessfulSixAndExactZeroSumSettlement(): void
    {
        $record = $this->record('6S', [6, 2, 2]);
        $sochi = PreferansScore::apply(PreferansScore::initial(self::IDS), $record, self::IDS, self::OPTIONS, false);
        self::assertSame(['a' => 2, 'b' => 0, 'c' => 0], $sochi['pool']);
        self::assertSame(4, $sochi['whists']['b']['a']);
        $totals = PreferansScore::totals($sochi, 20, false);
        self::assertSame([16, -8, -8], array_column($totals, 'numerator'));
        self::assertSame([3, 3, 3], array_column($totals, 'denominator'));
        $leningrad = PreferansScore::apply(PreferansScore::initial(self::IDS), $record, self::IDS, self::OPTIONS, true);
        self::assertSame([32, -16, -16], array_column(PreferansScore::totals($leningrad, 20, true), 'numerator'));
    }

    public function testGreedyAndGentlemanDefenceAndConsolation(): void
    {
        $record = [...$this->record('6S', [5, 3, 2]), 'whisters' => ['b']];
        $sochi = PreferansScore::apply(PreferansScore::initial(self::IDS), $record, self::IDS, self::OPTIONS, false);
        self::assertSame(2, $sochi['mountain']['a']);
        self::assertSame(12, $sochi['whists']['b']['a']);
        self::assertSame(2, $sochi['whists']['c']['a']);
        $len = PreferansScore::apply(PreferansScore::initial(self::IDS), $record, self::IDS, [...self::OPTIONS, 'gentleman' => true], true);
        self::assertSame(4, $len['mountain']['a']);
        self::assertSame(14, $len['whists']['b']['a']);
        self::assertSame(14, $len['whists']['c']['a']);
        $returned = PreferansScore::apply(
            PreferansScore::initial(self::IDS),
            [...$record, 'excluded' => 'c'],
            self::IDS,
            [...self::OPTIONS, 'gentleman' => true],
            true
        );
        self::assertSame(24, $returned['whists']['b']['a']);
        self::assertSame(0, $returned['whists']['c']['a']);
    }

    public function testWhistShortfallAndSecondWhisterResponsibility(): void
    {
        $six = PreferansScore::apply(PreferansScore::initial(self::IDS), $this->record('6S', [7, 2, 1]), self::IDS, self::OPTIONS, false);
        self::assertSame(['a' => 0, 'b' => 0, 'c' => 2], $six['mountain']);
        $eight = PreferansScore::apply(
            PreferansScore::initial(self::IDS),
            $this->record('8N', [10, 0, 0]),
            self::IDS,
            [...self::OPTIONS, 'responsibility' => 'half'],
            true
        );
        self::assertSame(['a' => 0, 'b' => 0, 'c' => 6], $eight['mountain']);
    }

    public function testMisereHalfWhistAndRaspasyProgression(): void
    {
        $misere = PreferansScore::apply(PreferansScore::initial(self::IDS), $this->record('misere', [2, 4, 4]), self::IDS, self::OPTIONS, true);
        self::assertSame(40, $misere['mountain']['a']);
        $half = PreferansScore::apply(PreferansScore::initial(self::IDS), [...$this->record('6S', [0, 0, 0]),
            'resolution' => 'half', 'half_whister' => 'b'], self::IDS, self::OPTIONS, true);
        self::assertSame(2, $half['pool']['a']);
        self::assertSame(8, $half['whists']['b']['a']);
        $first = PreferansScore::apply(PreferansScore::initial(self::IDS), $this->record('raspasy', [0, 4, 6]), self::IDS, self::OPTIONS, false);
        self::assertSame(1, $first['pool']['a']);
        self::assertSame(['a' => 0, 'b' => 4, 'c' => 6], $first['mountain']);
        $second = PreferansScore::apply($first, $this->record('raspasy', [3, 3, 4]), self::IDS, self::OPTIONS, false);
        self::assertSame(['a' => 0, 'b' => 4, 'c' => 8], $second['mountain']);
    }

    public function testSochiHelpAndLeningradUncappedPools(): void
    {
        $ledger = PreferansScore::initial(self::IDS);
        $ledger['pool'] = ['a' => 2, 'b' => 1, 'c' => 0];
        $record = [...$this->record('7N', [0, 0, 0]), 'resolution' => 'unopposed'];
        $sochi = PreferansScore::apply($ledger, $record, self::IDS, [...self::OPTIONS, 'pool' => 2], false);
        self::assertSame(['a' => 2, 'b' => 2, 'c' => 2], $sochi['pool']);
        self::assertSame(-1, $sochi['mountain']['a']);
        self::assertSame(['a' => 0, 'b' => 10, 'c' => 20], $sochi['whists']['a']);
        $len = PreferansScore::apply($ledger, $record, self::IDS, [...self::OPTIONS, 'pool' => 2], true);
        self::assertSame(['a' => 6, 'b' => 1, 'c' => 0], $len['pool']);
        self::assertSame(0, array_sum(array_column(PreferansScore::totals($len, 2, true), 'numerator')));
    }

    private function record(string $contract, array $tricks): array
    {
        return ['contract' => $contract, 'declarer' => 'a', 'tricks' => array_combine(self::IDS, $tricks),
            'whisters' => ['b', 'c'], 'resolution' => 'played', 'half_whister' => '', 'excluded' => ''];
    }
}
