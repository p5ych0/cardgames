<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Components;

use InvalidArgumentException;
use P5ych0\CardGames\Components\ChipLedger;
use P5ych0\CardGames\Components\Dice;
use P5ych0\CardGames\Runtime\RandomStream;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ResourceBoundaryTest extends TestCase
{
    public static function invalidBalances(): array
    {
        return [[[]], [[0 => 5]], [['bad id' => 5]], [['a' => -1]], [['a' => '5']], [['a' => 1.5]],
            [['a' => ChipLedger::MAX_SUPPLY + 1]], [['a' => ChipLedger::MAX_SUPPLY, 'b' => 1]]];
    }

    #[DataProvider('invalidBalances')]
    public function testMalformedBalancesAndExcessSupplyAreRejected(array $balances): void
    {
        $this->expectException(InvalidArgumentException::class);
        new ChipLedger($balances);
    }

    public function testSupplyLimitAndZeroTransferRemainExact(): void
    {
        $ledger = new ChipLedger(['source' => ChipLedger::MAX_SUPPLY, 'target' => 0]);
        $ledger->transfer('source', 'target', 0);
        $ledger->transfer('source', 'target', ChipLedger::MAX_SUPPLY);
        self::assertSame(['source' => 0, 'target' => ChipLedger::MAX_SUPPLY], $ledger->snapshot());
        self::assertSame(ChipLedger::MAX_SUPPLY, $ledger->total());
    }

    public static function invalidRolls(): array
    {
        return [[1, 1], [2147483648, 1], [6, 0], [6, 1001]];
    }

    #[DataProvider('invalidRolls')]
    public function testInvalidDiceBoundsLeaveRandomnessUnchanged(int $sides, int $count): void
    {
        $random = RandomStream::seeded('invalid-dice');
        $before = $random->snapshot();
        try {
            (new Dice($random))->roll($sides, $count);
            self::fail('Invalid roll accepted.');
        } catch (InvalidArgumentException) {
            self::assertSame($before, $random->snapshot());
        }
    }

    public static function invalidFaces(): array
    {
        return [[[]], [[1]], [[1 => 'a', 2 => 'b']], [array_fill(0, 10001, 'a')],
            [[false, 'a']], [['', 'a']], [["\xFF", 'a']], [[[], 'a']]];
    }

    #[DataProvider('invalidFaces')]
    public function testInvalidSymbolDiceDoNotConsumeTheStream(array $faces): void
    {
        $random = RandomStream::seeded('invalid-faces');
        try {
            (new Dice($random))->faces($faces);
            self::fail('Invalid faces accepted.');
        } catch (InvalidArgumentException) {
            self::assertSame(0, $random->snapshot()['counter']);
        }
    }
}
