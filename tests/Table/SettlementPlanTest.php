<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Table;

use InvalidArgumentException;
use OverflowException;
use P5ych0\CardGames\Game\ScoreValue;
use P5ych0\CardGames\Table\FundingAmount;
use P5ych0\CardGames\Table\MatchContext;
use P5ych0\CardGames\Table\ParticipantScore;
use P5ych0\CardGames\Table\SettlementEntry;
use P5ych0\CardGames\Table\SettlementPlan;
use P5ych0\CardGames\Table\TableMode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SettlementPlanTest extends TestCase
{
    public function testExactReturnsIncludeZeroAndRemainSeparateFromPointScores(): void
    {
        $entries = [$this->entry('123', 0), $this->entry('456', 2400)];
        $plan = new SettlementPlan($this->match(), TableMode::ProfileReserved, 'completed', 101, $entries);
        self::assertSame(0, $plan->entries[0]->returned->units);
        self::assertSame(2400, $plan->entries[1]->returned->units);
        self::assertSame(64, strlen($plan->fingerprint()));
        $score = new ParticipantScore('123', 'match', ['settlement' => new ScoreValue(-50, 3)]);
        $free = new SettlementPlan($this->match(), TableMode::ScoreOnly, 'completed', 101, scores: [$score]);
        self::assertSame([], $free->entries);
        self::assertSame(['numerator' => -50, 'denominator' => 3], $free->toArray()['scores'][0]['components']['settlement']);
    }

    public static function badPlans(): array
    {
        return [['duplicate-player'], ['duplicate-participation'], ['missing-reserve'], ['extra-unit'], ['empty']];
    }

    #[DataProvider('badPlans')]
    public function testInvalidRecipientsOrUnbalancedAmountsAreRejected(string $kind): void
    {
        $entries = [$this->entry('123', 1200), $this->entry('456', 1200)];
        $entries = match ($kind) {
            'duplicate-player' => [$entries[0], new SettlementEntry('123', 'other', '2', new FundingAmount('CHIP', 1200), new FundingAmount('CHIP', 1200), 'other-reserve')],
            'duplicate-participation' => [$entries[0], $entries[0]],
            'missing-reserve' => [new SettlementEntry('123', 'one', '1', new FundingAmount('CHIP', 1200), new FundingAmount('CHIP', 1200))],
            'extra-unit' => [$entries[0], $this->entry('456', 1201)],
            default => [],
        };
        $this->expectException(InvalidArgumentException::class);
        new SettlementPlan($this->match(), TableMode::ProfileReserved, 'completed', 101, $entries);
    }

    public function testAmountsRejectOverflow(): void
    {
        $this->expectException(OverflowException::class);
        FundingAmount::wholeChips(PHP_INT_MAX);
    }

    private function match(): MatchContext
    {
        return new MatchContext('table', 'match', 'session', 'holdem', 100);
    }

    private function entry(string $id, int $returned): SettlementEntry
    {
        return new SettlementEntry($id, 'participation-' . $id, 'seat-' . $id,
            new FundingAmount('CHIP', 1200), new FundingAmount('CHIP', $returned), 'reserve-' . $id);
    }
}
