<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Games\Common;

use InvalidArgumentException;
use P5ych0\CardGames\Games\Common\Cards;
use P5ych0\CardGames\Games\Common\Seats;
use P5ych0\CardGames\Games\Holdem\PokerHand;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RuleBoundaryTest extends TestCase
{
    public function testUnsupportedStandardPackIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Cards::pack(40);
    }

    public function testUnknownSeatCannotBecomeADealer(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Seats::after(['a', 'b'], 'outsider');
    }

    public function testNoEligibleReplacementIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Seats::next(['a', 'b'], 'a', []);
    }

    public static function invalidPokerHands(): array
    {
        return [[['SA', 'HA', 'DA', 'CA']], [['SA', 'HA', 'DA', 'CA', 'SK', 'HK', 'DK', 'CK']],
            [['SA', 'HA', 'DA', 'CA', 'SA']], [['SA', 'HA', 'DA', 'CA', 'bad']],
            [['SA', 'HA', 'DA', 'CA', 10]], [['SA', 'HA', 'DA', 'CA', []]],
            [['one' => 'SA', 'two' => 'HA', 'three' => 'DA', 'four' => 'CA', 'five' => 'SK']]];
    }

    #[DataProvider('invalidPokerHands')]
    public function testPokerEvaluatorRejectsMalformedAndDuplicateCards(array $cards): void
    {
        $this->expectException(InvalidArgumentException::class);
        PokerHand::best($cards);
    }
}
