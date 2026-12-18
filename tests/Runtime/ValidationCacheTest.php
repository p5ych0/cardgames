<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Runtime;

use InvalidArgumentException;
use P5ych0\CardGames\Runtime\GameServices;
use P5ych0\CardGames\Runtime\RandomStream;
use P5ych0\CardGames\Runtime\SystemClock;
use P5ych0\CardGames\Runtime\ValidationCache;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use stdClass;

final class ValidationCacheTest extends TestCase
{
    public function testValidationResultsCannotRetainExternalReferencesAcrossCopies(): void
    {
        $score = 4;
        $external = ['nested' => ['score' => &$score]];
        $cache = new ValidationCache();
        $cache->remember('history', [1], static fn (): array => $external);
        $copy = $cache->copy();
        $score = 999;
        self::assertSame(['nested' => ['score' => 4]], $cache->remember('history', [1], static fn (): array => []));
        self::assertSame(['nested' => ['score' => 4]], $copy->remember('history', [1], static fn (): array => []));
    }

    public function testCyclicInputFailsInsteadOfRecursingIndefinitely(): void
    {
        $input = [];
        $input['self'] = &$input;
        $this->expectException(InvalidArgumentException::class);
        (new ValidationCache())->remember('cycle', $input, static fn (): array => []);
    }

    public function testCopiesAreIndependentAndNewRequestsCannotTrustOldValidation(): void
    {
        $services = new GameServices(RandomStream::seeded('memo'), new SystemClock());
        $calls = 0;
        $check = static function () use (&$calls): array {
            ++$calls;

            return ['score' => 4];
        };
        $services->validation->remember('history', ['record' => 1], $check);
        $copy = $services->copy();
        self::assertSame(['score' => 4], $copy->validation->remember('history', ['record' => 1], $check));
        self::assertSame(1, $calls);
        $copy->validation->remember('history', ['record' => 2], $check);
        $services->validation->remember('history', ['record' => 1], $check);
        self::assertSame(2, $calls);
        $fresh = new GameServices(RandomStream::restore($services->random->snapshot()), new SystemClock());
        $fresh->validation->remember('history', ['record' => 1], $check);
        self::assertSame(3, $calls);
    }

    public function testFailedValidationIsNeverMemoizedAndValuesCannotAlias(): void
    {
        $cache = new ValidationCache();
        try {
            $cache->remember('history', [1], static function (): array {
                throw new RuntimeException('Invalid history.');
            });
            self::fail('Invalid history accepted.');
        } catch (RuntimeException) {
            self::assertSame([2], $cache->remember('history', [1], static fn (): array => [2]));
        }
        $value = $cache->remember('history', [1], static fn (): array => []);
        $value[0] = 9;
        self::assertSame([2], $cache->remember('history', [1], static fn (): array => []));
        $this->expectException(InvalidArgumentException::class);
        $cache->remember('objects', [new stdClass()], static fn (): array => []);
    }
}
