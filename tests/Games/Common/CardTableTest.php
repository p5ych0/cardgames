<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Games\Common;

use DomainException;
use InvalidArgumentException;
use P5ych0\CardGames\Games\Common\Cards;
use P5ych0\CardGames\Games\Common\CardTable;
use P5ych0\CardGames\Runtime\OrderedShuffle;
use P5ych0\CardGames\Runtime\RandomStream;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CardTableTest extends TestCase
{
    public function testCreateCollectAndResetPreservePhysicalCardsAcrossStrategies(): void
    {
        $table = CardTable::create(Cards::pack(32), ['hand', 'pile'], new OrderedShuffle(range(0, 31)));
        $table->draw('hand', 2);
        self::assertSame([0, 1], $table->ids('hand'));
        $table->moveAll('hand', 'pile');
        $table->discard('pile');
        $physical = $table->snapshot()['deck']['physical_ids'];
        $random = RandomStream::seeded('reset-table');
        $table->reset($random);
        self::assertSame(['hand' => [], 'pile' => []], $table->snapshot()['zones']);
        self::assertSame($physical, $table->snapshot()['deck']['physical_ids']);
        self::assertSame([], $table->deck->discarded());
        self::assertGreaterThan(0, $random->snapshot()['counter']);
        $table->collect();
        self::assertSame(range(0, 31), $table->snapshot()['deck']['stock']);
    }

    public static function invalidMoves(): array
    {
        return [[0, 'hand', 'hand'], [1, 'hand', 'pile'], [0, 'missing', 'pile'], [0, 'hand', 'missing']];
    }

    #[DataProvider('invalidMoves')]
    public function testIllegalTransfersPreserveEveryZone(int $id, string $from, string $to): void
    {
        $table = CardTable::create(Cards::pack(32), ['hand', 'pile'], new OrderedShuffle(range(0, 31)));
        $table->draw('hand');
        $before = $table->snapshot();
        try {
            $table->move($id, $from, $to);
            self::fail('Unavailable card transfer accepted.');
        } catch (DomainException) {
            self::assertSame($before, $table->snapshot());
        }
    }

    public static function invalidSelections(): array
    {
        return [['c01'], ['c-1'], ['c999'], ['SA'], ['0']];
    }

    #[DataProvider('invalidSelections')]
    public function testCardSelectionMustReferToAnAvailablePhysicalId(string $value): void
    {
        $table = CardTable::create(Cards::pack(32), ['hand'], new OrderedShuffle(range(0, 31)));
        $table->draw('hand');
        $this->expectException(DomainException::class);
        $table->select($value, 'hand');
    }

    public function testCatalogMismatchInAnOtherwiseValidCheckpointIsRejected(): void
    {
        $table = CardTable::unshuffled(Cards::pack(32), ['hand']);
        $this->expectException(InvalidArgumentException::class);
        CardTable::restore($table->snapshot(), Cards::pack(36), ['hand']);
    }
}
