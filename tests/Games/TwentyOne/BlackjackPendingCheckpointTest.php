<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Games\TwentyOne;

use InvalidArgumentException;
use P5ych0\CardGames\Game\Viewer;
use PHPUnit\Framework\TestCase;

final class BlackjackPendingCheckpointTest extends TestCase
{
    public function testBettingQueueCannotSkipAFundedSeatWhenRestored(): void
    {
        [$registry, $session] = BankingScenario::start([], 3, [
            'stack' => 100,
            'bank' => 45,
            'min-bet' => 10,
            'max-bet' => 100,
            'bank-policy' => 'reserve_minimum_for_pending_seats',
        ]);
        $snapshot = $session->snapshot();
        $state = $snapshot['state']['state'];
        self::assertSame('betting', $state['phase']);
        self::assertSame('p1', $state['actor']);
        self::assertSame(['p1', 'p2', 'p3'], $state['pending']);
        self::assertSame($state['order'], $state['pending']);

        $restored = $registry->restore($snapshot);
        self::assertSame($snapshot, $restored->snapshot());
        $amount = $restored->view(new Viewer('p1'))->actions['bet']->input->fields['amount'];
        self::assertSame(10, $amount->minimum);
        self::assertSame(10, $amount->maximum);

        $snapshot['state']['state']['pending'] = ['p1', 'p3'];
        $this->expectException(InvalidArgumentException::class);
        $registry->restore($snapshot);
    }

    public function testInsuranceMustKeepTheRemainingBettorsAndExcludeSitOuts(): void
    {
        [$registry, $game] = BankingScenario::start(['S2', 'C3', 'D4', 'HA', 'H8', 'D6', 'CQ', 'S9'], 4);
        BankingScenario::act($game, 'bet', ['amount' => 10]);
        BankingScenario::act($game, 'sit-out');
        BankingScenario::act($game, 'bet', ['amount' => 10]);
        BankingScenario::act($game, 'bet', ['amount' => 10]);
        $snapshot = $game->snapshot();
        self::assertSame('insurance', $snapshot['state']['state']['phase']);
        self::assertSame(['p1', 'p3', 'p4'], $snapshot['state']['state']['pending']);
        foreach ([['p1', 'p4'], ['p1', 'p2', 'p3', 'p4'], ['p1', 'p3']] as $pending) {
            $corrupt = $snapshot;
            $corrupt['state']['state']['pending'] = $pending;
            try {
                $registry->restore($corrupt);
                self::fail('A corrupt insurance queue was restored.');
            } catch (InvalidArgumentException) {
                self::assertSame($snapshot, $registry->restore($snapshot)->snapshot());
            }
        }
        BankingScenario::act($game, 'insure');
        BankingScenario::act($game, 'decline');
        $after = $game->snapshot();
        self::assertSame(['p4'], $after['state']['state']['pending']);
        self::assertSame($after, $registry->restore($after)->snapshot());
        $after['state']['state']['actor'] = 'p1';
        $after['state']['state']['pending'] = ['p1', 'p3', 'p4'];
        $this->expectException(InvalidArgumentException::class);
        $registry->restore($after);
    }

    public function testBettingCanSkipAnUnfundedSeatWhenItReachesTheFront(): void
    {
        [$registry, $game] = BankingScenario::start(['S5', 'C+', 'D6', 'H8'], 3,
            ['stack' => 10, 'min-bet' => 10, 'bank-policy' => 'reserve_minimum_for_pending_seats']);
        BankingScenario::act($game, 'sit-out');
        BankingScenario::act($game, 'bet', ['amount' => 10]);
        BankingScenario::act($game, 'sit-out');
        BankingScenario::act($game, 'stand');
        BankingScenario::act($game, 'next');
        $before = $game->snapshot();
        self::assertSame(0, $before['state']['state']['chips']['player-p2']);
        self::assertSame(['p1', 'p2', 'p3'], $before['state']['state']['pending']);
        $game = $registry->restore($before);
        BankingScenario::act($game, 'bet', ['amount' => 10]);
        $after = $game->snapshot();
        self::assertSame(['p3'], $after['state']['state']['pending']);
        self::assertSame($after, $registry->restore($after)->snapshot());
        $after['state']['state']['actor'] = 'p2';
        $after['state']['state']['pending'] = ['p2', 'p3'];
        $this->expectException(InvalidArgumentException::class);
        $registry->restore($after);
    }
}
