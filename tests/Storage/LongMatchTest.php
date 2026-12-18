<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Storage;

use P5ych0\CardGames\Tests\Games\Preferans\PreferansScenario;
use P5ych0\CardGames\Tests\Support\FilesystemTestCase;
use P5ych0\CardGames\Tests\Support\LongMatch;
use PHPUnit\Framework\Attributes\Group;

final class LongMatchTest extends FilesystemTestCase
{
    #[Group('long-match')]
    public function testTwoHundredRealHandsPersistAndFinishWithIndependentExactScoring(): void
    {
        $scenario = new LongMatch(PreferansScenario::registry(), $this->directory);
        $result = $scenario->run();
        self::assertSame(200, $result['hands']);
        self::assertTrue($result['terminal']);
        self::assertSame([1, 50, 180, 182, 199, 200], array_keys($result['sizes_bytes']));
        self::assertSame([1, 50, 200], array_keys($scenario->samples()));
        self::assertSame(0, array_sum(array_column($result['final_score'], 0)));
        self::assertLessThan(1048576, $result['sizes_bytes'][200]);
    }
}
