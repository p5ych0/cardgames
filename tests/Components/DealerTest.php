<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Components;

use DomainException;
use InvalidArgumentException;
use P5ych0\CardDeck\Deck;
use P5ych0\CardGames\Components\Dealer;
use P5ych0\CardGames\Games\Common\Cards;
use P5ych0\CardGames\Runtime\RandomStream;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DealerTest extends TestCase
{
    public function testPlayerPreferencesSurviveReplacementAndRestoreWithoutRandomWork(): void
    {
        $dealer = new Dealer(['alice', 'bob']);
        $deck = Deck::from(Cards::pack(32));
        $random = RandomStream::seeded('dealer');
        foreach (['alice' => 'riffle', 'bob' => 'hindu'] as $seat => $type) {
            $dealer->begin($seat, null, 1, 31);
            $dealer->shuffle($deck, $random, $seat, $type);
            $dealer->complete($seat);
            $dealer = Dealer::restore($dealer->snapshot(), ['alice', 'bob']);
        }
        $before = $random->snapshot();
        $dealer->begin('alice', 'bob', 4, 28);
        self::assertSame('riffle', $dealer->previousChoice('alice'));
        self::assertSame('hindu', $dealer->previousChoice('bob'));
        self::assertSame($before, $random->snapshot());
        $dealer->shuffle($deck, $random, 'alice', $dealer->previousChoice('alice'));
        $beforeCut = array_column($deck->stock(), 'id');
        $dealer->cut($deck, 'bob', 28);
        self::assertSame([...array_slice($beforeCut, -28), ...array_slice($beforeCut, 0, -28)], array_column($deck->stock(), 'id'));
        $dealer->complete('alice');
        self::assertSame($dealer->snapshot(), Dealer::restore($dealer->snapshot(), ['alice', 'bob'])->snapshot());
    }

    public function testAutomaticDealerCanBeReplacedByAParticipantBetweenDeals(): void
    {
        $dealer = new Dealer(['alice']);
        $deck = Deck::from(Cards::pack(32));
        $random = RandomStream::seeded('house');
        $dealer->begin(Dealer::HOUSE, 'alice', 1, 31);
        $dealer->shuffle($deck, $random, Dealer::HOUSE, 'overhand');
        $dealer->cut($deck, 'alice', 1);
        $dealer->complete(Dealer::HOUSE);
        $dealer->begin('alice', null, 1, 31);
        self::assertSame('', $dealer->previousChoice('alice'));
        self::assertSame('overhand', $dealer->previousChoice(Dealer::HOUSE));
        self::assertSame('alice', $dealer->current()['seat']);
    }

    public function testCannotReplaceDealerBeforeCompletingTheDeal(): void
    {
        $dealer = new Dealer(['alice', 'bob']);
        $dealer->begin('alice', 'bob', 1, 31);
        $before = $dealer->snapshot();
        try {
            $dealer->begin('bob', 'alice', 1, 31);
            self::fail('Replacement during a pending deal accepted.');
        } catch (DomainException) {
            self::assertSame($before, $dealer->snapshot());
        }
    }

    public static function illegalSteps(): array
    {
        return [['wrong-shuffler'], ['early-cut'], ['early-deal'], ['wrong-cutter'], ['small-cut'], ['large-cut'], ['repeat-cut'], ['wrong-dealer']];
    }

    #[DataProvider('illegalSteps')]
    public function testWrongActorsAndPhasesLeaveTheDealerAndPackUnchanged(string $step): void
    {
        $dealer = new Dealer(['alice', 'bob']);
        $deck = Deck::from(Cards::pack(32));
        $random = RandomStream::seeded('wrong');
        $dealer->begin('alice', 'bob', 4, 28);
        if (!in_array($step, ['wrong-shuffler', 'early-cut', 'early-deal'], true)) {
            $dealer->shuffle($deck, $random, 'alice', 'uniform');
        }
        if (in_array($step, ['repeat-cut', 'wrong-dealer'], true)) {
            $dealer->cut($deck, 'bob', 4);
        }
        $before = [$dealer->snapshot(), $deck->snapshot(), $random->snapshot()];
        try {
            match ($step) {
                'wrong-shuffler' => $dealer->shuffle($deck, $random, 'bob', 'uniform'),
                'early-deal', 'wrong-dealer' => $dealer->complete('bob'),
                'wrong-cutter' => $dealer->cut($deck, 'alice', 4),
                'small-cut' => $dealer->cut($deck, 'bob', 3),
                'large-cut' => $dealer->cut($deck, 'bob', 29),
                default => $dealer->cut($deck, 'bob', 4),
            };
            self::fail('An invalid dealing step was accepted.');
        } catch (DomainException|InvalidArgumentException) {
            self::assertSame($before, [$dealer->snapshot(), $deck->snapshot(), $random->snapshot()]);
        }
    }

    public function testMissingAssignmentAndUnknownParticipantAreRejected(): void
    {
        $dealer = new Dealer(['alice']);
        try {
            $dealer->previousChoice('outsider');
            self::fail('Unknown participant accepted.');
        } catch (InvalidArgumentException) {
            self::assertSame([], $dealer->snapshot()['rounds']);
        }
        $this->expectException(DomainException::class);
        $dealer->current();
    }
}
