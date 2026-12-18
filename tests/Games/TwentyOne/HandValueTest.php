<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Games\TwentyOne;

use P5ych0\CardGames\Games\TwentyOne\HandValue;
use PHPUnit\Framework\TestCase;

final class HandValueTest extends TestCase
{
    public function testOchkoAndBlackjackUseDifferentFacesAndAces(): void
    {
        self::assertSame(9, HandValue::of(['SJ', 'HQ', 'DK'], false, [])['total']);
        self::assertTrue(HandValue::of(['SJ', 'HQ', 'DK'], true, [])['bust']);
        self::assertTrue(HandValue::of(['SA', 'HA'], false, [])['bust']);
        self::assertTrue(HandValue::of(['SA', 'HA'], false, ['golden-aces' => true])['golden']);
        self::assertSame(12, HandValue::of(['SA', 'HA'], true, [])['total']);
        self::assertSame(17, HandValue::of(['SA', 'H6', 'D+'], true, [])['total']);
        self::assertFalse(HandValue::of(['SA', 'H6', 'D+'], true, [])['soft']);
        self::assertSame(17, HandValue::of(['SA', 'H6', 'D+'], false, ['ace-low' => true])['total']);
    }

    public function testNaturalSplitAndExactHalfChipPayouts(): void
    {
        $natural = HandValue::of(['SA', 'HK'], true, []);
        $split = HandValue::of(['SA', 'HK'], true, [], true);
        $dealer = HandValue::of(['S+', 'H9'], true, []);
        self::assertSame(25, HandValue::payout($natural, $dealer, 10, true, [], 'stand'));
        self::assertSame(20, HandValue::payout($split, $dealer, 10, true, [], 'stand'));
        self::assertSame(10, HandValue::payout($natural, $natural, 10, true, [], 'stand'));
        self::assertSame(0, HandValue::payout($split, $natural, 10, true, [], 'stand'));
        self::assertSame(5, HandValue::payout($split, $dealer, 10, true, [], 'surrender'));
    }

    public function testOchkoInstantWinsAndTieVariations(): void
    {
        $twenty = HandValue::of(['S+', 'H+'], false, []);
        self::assertSame(0, HandValue::payout($twenty, $twenty, 20, false, ['ties' => 'bank'], 'stand'));
        self::assertSame(20, HandValue::payout($twenty, $twenty, 20, false, ['ties' => 'push'], 'stand'));
        $twentyOne = HandValue::of(['SA', 'H+'], false, []);
        self::assertSame(40, HandValue::payout($twentyOne, $twentyOne, 20, false, ['instant-21' => true], 'stand'));
    }
}
