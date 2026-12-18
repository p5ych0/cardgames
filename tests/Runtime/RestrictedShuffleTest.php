<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Runtime;

use InvalidArgumentException;
use P5ych0\CardGames\Runtime\RandomStream;
use P5ych0\CardGames\Runtime\ShuffleCatalog;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RestrictedShuffleTest extends TestCase
{
    public function testChoicesValidationAndCreationUseTheSameImmutableAllowList(): void
    {
        $catalog = new ShuffleCatalog(allowed: ['uniform']);
        self::assertSame(['uniform'], array_keys($catalog->choices()));
        $random = RandomStream::seeded('restricted');
        $catalog->create('uniform', 1, $random)->shuffle([0, 1, 2]);
        $before = $random->snapshot();
        foreach (['hindu', 'riffle', 'overhand', 'custom'] as $id) {
            try {
                $catalog->create($id, 1, $random);
                self::fail('Disallowed strategy created.');
            } catch (InvalidArgumentException) {
                self::assertSame($before, $random->snapshot());
            }
            try {
                $catalog->require($id);
                self::fail('Disallowed strategy required.');
            } catch (InvalidArgumentException) {
                self::assertArrayNotHasKey($id, $catalog->choices());
            }
        }
    }

    public static function badLists(): array
    {
        return [[[]], [['unknown']], [['uniform', 'uniform']], [[0]], [['a' => 'uniform']]];
    }

    #[DataProvider('badLists')]
    public function testEmptyOrMalformedAllowListsFail(array $allowed): void
    {
        $this->expectException(InvalidArgumentException::class);
        new ShuffleCatalog(allowed: $allowed);
    }
}
