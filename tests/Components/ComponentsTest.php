<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Components;

use DomainException;
use InvalidArgumentException;
use P5ych0\CardGames\Components\ChipLedger;
use P5ych0\CardGames\Components\Dice;
use P5ych0\CardGames\Runtime\RandomStream;
use PHPUnit\Framework\TestCase;

final class ComponentsTest extends TestCase
{
    public function testCardsAndDiceShareAnExactlyRestorableStream(): void
    {
        $stream = RandomStream::seeded('cards-and-dice');
        $dice = new Dice($stream);
        $first = $dice->roll(6, 5);
        self::assertGreaterThanOrEqual(1, min($first));
        self::assertLessThanOrEqual(6, max($first));
        $saved = $stream->snapshot();
        $faces = $dice->faces(['hit', 'hit', 'miss', 'shield'], 20);
        $cards = $stream->shuffle(['a', 'b', 'c', 'd']);
        $restored = RandomStream::restore($saved);
        self::assertSame($faces, (new Dice($restored))->faces(['hit', 'hit', 'miss', 'shield'], 20));
        self::assertSame($cards, $restored->shuffle(['a', 'b', 'c', 'd']));
    }

    public function testInvalidDiceDoNotConsumeRandomness(): void
    {
        $stream = RandomStream::seeded('dice');
        $before = $stream->snapshot();
        try {
            (new Dice($stream))->roll(1);
            self::fail('One-sided dice must be rejected.');
        } catch (InvalidArgumentException) {
            self::assertSame($before, $stream->snapshot());
        }
        try {
            (new Dice($stream))->faces(['valid', false]);
            self::fail('Invalid faces must be rejected.');
        } catch (InvalidArgumentException) {
            self::assertSame($before, $stream->snapshot());
        }
    }

    public function testEscrowTransfersConserveChipsAndRejectOverdraft(): void
    {
        $chips = new ChipLedger(['player' => 100, 'pot' => 0, 'bank' => 200]);
        $chips->transfer('player', 'pot', 30);
        $chips->transfer('bank', 'pot', 60);
        $chips->transfer('pot', 'player', 90);
        self::assertSame(['player' => 160, 'pot' => 0, 'bank' => 140], $chips->snapshot());
        self::assertSame(300, (new ChipLedger($chips->snapshot()))->total());
        try {
            $chips->transfer('player', 'bank', 161);
            self::fail('Cannot wager unavailable chips.');
        } catch (DomainException) {
            self::assertSame(160, $chips->balance('player'));
            self::assertSame(300, $chips->total());
        }
    }
}
