<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Runtime;

use InvalidArgumentException;
use P5ych0\CardGames\Runtime\GameServices;
use P5ych0\CardGames\Runtime\RandomStream;
use P5ych0\CardGames\Runtime\SystemClock;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class RandomStreamTest extends TestCase
{
    public function testKnownVectorMatchesIndependentPythonHmacCalculation(): void
    {
        $random = RandomStream::seeded('reference');
        $actual = [];
        for ($index = 0; $index < 6; ++$index) {
            $actual[] = $random->integer(-50, 50);
        }
        self::assertSame([-34, -24, -2, 30, 18, -35], $actual);
        self::assertSame(6, $random->snapshot()['counter']);
    }

    public function testRejectionSamplingDoesNotUseBiasedRemainders(): void
    {
        $random = RandomStream::seeded('reference');
        $actual = [];
        for ($index = 0; $index < 6; ++$index) {
            $actual[] = $random->integer(-1, 2147483647);
        }
        self::assertSame([363331153, 1536254465, 1374819016, 176769863, 537492926, 144434633], $actual);
        self::assertSame(8, $random->snapshot()['counter']);
    }

    public function testFullSignedRangeSingletonAndFuturePermutations(): void
    {
        $random = RandomStream::seeded('reference');
        self::assertSame(363331154 - 2147483648, $random->integer(-2147483648, 2147483647));
        self::assertSame(-7, $random->integer(-7, -7));
        $copy = RandomStream::restore($random->snapshot());
        $values = ['a' => 'duplicate', 'b' => 'duplicate', 'c' => 'unique', 'd' => 'fourth'];
        $shuffled = $random->shuffle($values);
        self::assertSame($shuffled, $copy->shuffle($values));
        self::assertEqualsCanonicalizing(array_values($values), $shuffled);
        self::assertTrue(array_is_list($shuffled));
        self::assertSame([], $random->shuffle([]));
        self::assertSame(['only'], $random->shuffle(['only']));
    }

    public function testSecureStreamsAndServiceCopiesHaveIndependentState(): void
    {
        $first = RandomStream::secure();
        $second = RandomStream::secure();
        self::assertNotSame($first->snapshot()['key'], $second->snapshot()['key']);
        self::assertMatchesRegularExpression('/\A[0-9a-f]{64}\z/', $first->snapshot()['key']);
        $clock = new SystemClock();
        $services = new GameServices($first, $clock);
        $copy = $services->copy();
        self::assertSame($clock, $copy->clock);
        $copy->random->integer(1, 6);
        self::assertSame(0, $services->random->snapshot()['counter']);
        self::assertLessThanOrEqual(time() + 1, $clock->now());
        self::assertGreaterThanOrEqual(time() - 1, $clock->now());
    }

    #[DataProvider('invalidBounds')]
    public function testInvalidBoundsDoNotConsumeRandomness(int $minimum, int $maximum): void
    {
        $random = RandomStream::seeded('bounds');
        try {
            $random->integer($minimum, $maximum);
            self::fail('Invalid bounds accepted.');
        } catch (InvalidArgumentException) {
            self::assertSame(0, $random->snapshot()['counter']);
        }
    }

    public static function invalidBounds(): array
    {
        return [[1, 0], [-2147483649, 0], [0, 2147483648]];
    }

    #[DataProvider('invalidStates')]
    public function testMalformedStreamStateIsRejected(array $changes): void
    {
        $state = array_replace(RandomStream::seeded('saved')->snapshot(), $changes);
        $this->expectException(InvalidArgumentException::class);
        RandomStream::restore($state);
    }

    public static function invalidStates(): array
    {
        return [[['algorithm' => 'unknown']], [['key' => null]], [['key' => 'short']], [['key' => str_repeat('G', 64)]],
            [['counter' => -1]], [['counter' => '0']], [['extra' => true]]];
    }

    public function testExhaustionNeverWrapsTheCounter(): void
    {
        $state = RandomStream::seeded('exhausted')->snapshot();
        $state['counter'] = PHP_INT_MAX;
        $this->expectException(RuntimeException::class);
        RandomStream::restore($state)->integer(0, 1);
    }
}
