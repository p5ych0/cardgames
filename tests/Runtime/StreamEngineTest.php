<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Runtime;

use P5ych0\CardGames\Runtime\RandomStream;
use P5ych0\CardGames\Runtime\StreamEngine;
use PHPUnit\Framework\TestCase;
use Random\RandomException;

final class StreamEngineTest extends TestCase
{
    public function testProducesEightBytesAndReplaysAcrossTheFullBitWidth(): void
    {
        $random = RandomStream::seeded('engine');
        $engine = new StreamEngine($random);
        $copy = new StreamEngine(RandomStream::restore($random->snapshot()));
        $samples = [];
        for ($index = 0; $index < 16; ++$index) {
            $bytes = $engine->generate();
            self::assertSame(8, strlen($bytes));
            self::assertSame($bytes, $copy->generate());
            array_push($samples, ...array_values(unpack('V2', $bytes)));
        }
        self::assertSame(32, $random->snapshot()['counter']);
        self::assertLessThan(2147483648, min($samples));
        self::assertGreaterThan(2147483647, max($samples));
    }

    public function testExhaustionIsReportedAsARandomEngineFailure(): void
    {
        $snapshot = RandomStream::seeded('exhausted')->snapshot();
        $snapshot['counter'] = PHP_INT_MAX;
        $this->expectException(RandomException::class);
        (new StreamEngine(RandomStream::restore($snapshot)))->generate();
    }
}
