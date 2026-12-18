<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Games\Preferans;

use P5ych0\CardGames\Games\Preferans\PreferansModule;
use P5ych0\CardGames\Games\Preferans\PreferansScore;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PreferansTableScoreTest extends TestCase
{
    private const array IDS = ['a', 'b', 'c', 'd'];

    public function testReturningDealerOwnsTricksAndLiabilityWithoutDuplicateConsolation(): void
    {
        foreach ([false, true] as $leningrad) {
            $record = [...$this->record(), 'dealer_hand' => 'b', 'dealer_offer' => 'half',
                'whisters' => ['d'], 'half_whister' => 'c', 'excluded' => 'c',
                'tricks' => ['a' => 5, 'b' => 2, 'c' => 3, 'd' => 0]];
            $ledger = $this->score($record, $leningrad);
            self::assertSame($leningrad ? 24 : 12, $ledger['whists']['d']['a']);
            self::assertSame($leningrad ? 4 : 2, $ledger['whists']['b']['a']);
            self::assertSame(0, $ledger['whists']['c']['a']);
            $record['tricks'] = ['a' => 8, 'b' => 1, 'c' => 1, 'd' => 0];
            $ledger = $this->score($record, $leningrad);
            self::assertSame(4, $ledger['mountain']['d']);
            self::assertSame(0, $ledger['mountain']['b']);
            self::assertSame(0, $ledger['mountain']['c']);
        }
    }

    public function testDealerGetsConsolationButDoesNotShareWhisterTricks(): void
    {
        foreach ([false, true] as $leningrad) {
            $ledger = $this->score($this->record(), $leningrad);
            self::assertSame($leningrad ? 4 : 2, $ledger['whists']['d']['a']);
            self::assertSame($leningrad ? 14 : 12, $ledger['whists']['b']['a']);
            self::assertSame($leningrad ? 14 : 2, $ledger['whists']['c']['a']);
            self::assertSame(0, $ledger['mountain']['d']);
            self::assertSame(0, array_sum(array_column(PreferansScore::totals($ledger, 20, $leningrad), 'numerator')));
        }
    }

    public static function bonuses(): array
    {
        return [[['SA', 'HA'], 3], [['SA', 'SK'], 2], [['S7', 'HA'], 1], [['HQ', 'HK'], 1], [['S7', 'H7'], 0]];
    }

    #[DataProvider('bonuses')]
    public function testKittyBonusIsExplicitAndUsesFinalContractPrice(array $kitty, int $tricks): void
    {
        $record = [...$this->record(), 'kitty' => $kitty];
        self::assertSame(2, $this->score($record)['whists']['d']['a']);
        self::assertSame(2 * (1 + $tricks), $this->score($record, options: ['dealer-kitty' => true])['whists']['d']['a']);
        self::assertSame(4 * (1 + $tricks), $this->score($record, true, ['dealer-kitty' => true])['whists']['d']['a']);
        $unopposed = [...$record, 'resolution' => 'unopposed'];
        self::assertSame(2 * $tricks, $this->score($unopposed, options: ['dealer-kitty' => true])['whists']['d']['a']);
    }

    public function testRaspasyAmnestyAndZeroTrickPoolIncludeTheDealer(): void
    {
        $record = [...$this->record(), 'contract' => 'raspasy', 'declarer' => '', 'tricks' => ['a' => 3, 'b' => 3, 'c' => 4, 'd' => 0]];
        $ledger = $this->score($record);
        self::assertSame(['a' => 3, 'b' => 3, 'c' => 4, 'd' => 0], $ledger['mountain']);
        self::assertSame(1, $ledger['pool']['d']);
        $record['tricks'] = ['a' => 2, 'b' => 3, 'c' => 3, 'd' => 2];
        self::assertSame(['a' => 0, 'b' => 1, 'c' => 1, 'd' => 0], $this->score($record)['mountain']);
    }

    public function testDummyTricksBelongToSoleDefenderWithoutAnExtraConsolationAccount(): void
    {
        $ids = ['a', 'b'];
        $options = (new PreferansModule())->definition()->options->normalize([]);
        $record = [...$this->record(), 'tricks' => ['a' => 5, 'b' => 3, '@dummy' => 2]];
        $ledger = PreferansScore::apply(PreferansScore::initial($ids), $record, $ids, $options, false);
        self::assertSame(['a' => 2, 'b' => 0], $ledger['mountain']);
        self::assertSame(['a' => 12, 'b' => 0], $ledger['whists']['b']);
        self::assertArrayNotHasKey('@dummy', $ledger['pool']);
        $record['contract'] = 'raspasy';
        $record['tricks'] = ['a' => 6, 'b' => 4, '@dummy' => 0];
        $ledger = PreferansScore::apply(PreferansScore::initial($ids), $record, $ids, $options, false);
        self::assertSame(['a' => 2, 'b' => 0], $ledger['mountain']);
        self::assertSame(['a' => 0, 'b' => 0], $ledger['pool']);
    }

    private function score(array $record, bool $leningrad = false, array $options = []): array
    {
        $options = (new PreferansModule($leningrad))->definition()->options->normalize($options);

        return PreferansScore::apply(PreferansScore::initial(self::IDS), $record, self::IDS, $options, $leningrad);
    }

    private function record(): array
    {
        return ['dealer' => 'd', 'contract' => '6S', 'declarer' => 'a', 'kitty' => ['S7', 'H7'],
            'tricks' => ['a' => 5, 'b' => 3, 'c' => 2, 'd' => 0], 'whisters' => ['b'],
            'resolution' => 'played', 'half_whister' => '', 'excluded' => ''];
    }
}
