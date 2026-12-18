<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Games\TwentyOne;

use InvalidArgumentException;
use P5ych0\CardGames\Game\GameRegistry;
use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Game\Viewer;
use P5ych0\CardGames\Games\TwentyOne\BankCoverage;
use P5ych0\CardGames\Games\TwentyOne\TwentyOneModule;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BankCoverageTest extends TestCase
{
    public function testMaximumBetsPreserveMinimumForEveryFollowingSeat(): void
    {
        [$registry, $game] = BankingScenario::start(['S8', 'H7', 'D6', 'CA', 'H8', 'S9', 'C7', 'D8'], 3, [
            'bank' => 45, 'min-bet' => 10, 'max-bet' => 100, 'bank-policy' => 'reserve_minimum_for_pending_seats',
        ]);
        foreach (['p1', 'p2', 'p3'] as $id) {
            $maximum = $game->view(new Viewer($id))->actions['bet']->input->fields['amount']->maximum;
            self::assertSame(10, $maximum);
            $copy = $registry->restore($game->snapshot());
            BankingScenario::act($game, 'bet', ['amount' => $maximum]);
            BankingScenario::act($copy, 'bet', ['amount' => $maximum]);
            self::assertSame($game->snapshot(), $copy->snapshot());
        }
        self::assertSame(0, $game->snapshot()['state']['state']['chips']['bank']);
        foreach (['p1', 'p2', 'p3'] as $id) {
            self::assertArrayNotHasKey('insure', $game->view(new Viewer($id))->actions);
            BankingScenario::act($game, 'decline');
        }
        $actions = $game->view(new Viewer('p1'))->actions;
        self::assertArrayNotHasKey('split', $actions);
        self::assertArrayNotHasKey('double', $actions);
        BankingScenario::finish($game);
        self::assertSame($game->snapshot(), $registry->restore($game->snapshot())->snapshot());
    }

    public function testSittingOutReleasesProtectionForLaterBets(): void
    {
        [, $game] = BankingScenario::start([], 3, ['bank' => 45, 'min-bet' => 10, 'max-bet' => 100,
            'bank-policy' => 'reserve_minimum_for_pending_seats']);
        BankingScenario::act($game, 'sit-out');
        self::assertSame(20, $game->view(new Viewer('p2'))->actions['bet']->input->fields['amount']->maximum);
        BankingScenario::act($game, 'bet', ['amount' => 20]);
        self::assertSame(10, $game->view(new Viewer('p3'))->actions['bet']->input->fields['amount']->maximum);
    }

    public static function insufficientBanks(): array
    {
        return [[true, 3, ['bank' => 15, 'min-bet' => 10]], [false, 4, ['stack' => 10, 'min-bet' => 5]]];
    }

    #[DataProvider('insufficientBanks')]
    public function testGuaranteedModeRejectsAnInitiallyUnderfundedBank(bool $blackjack, int $count, array $options): void
    {
        $registry = new GameRegistry([new TwentyOneModule($blackjack)]);
        $profile = $blackjack ? 'blackjack' : 'ochko';
        $registry->validateSetup($profile, GameSetup::numbered($count, $options));
        $this->expectException(InvalidArgumentException::class);
        $registry->start($profile, GameSetup::numbered($count, [...$options, 'bank-policy' => 'reserve_minimum_for_pending_seats']));
    }

    public function testContinuationUsesExactHalfChipsAndFundedSeatCount(): void
    {
        $setup = GameSetup::numbered(3, ['min-bet' => 10, 'bank-policy' => 'reserve_minimum_for_pending_seats']);
        $policy = new BankCoverage($setup, true);
        $balances = ['player-p1' => 20, 'player-p2' => 20, 'player-p3' => 20, 'bank' => 89];
        self::assertFalse($policy->canContinue($balances, ''));
        $balances['bank'] = 90;
        self::assertTrue($policy->canContinue($balances, ''));
        $balances['player-p3'] = 19;
        $balances['bank'] = 60;
        self::assertTrue($policy->canContinue($balances, ''));
        $balances['bank'] = 59;
        self::assertFalse($policy->canContinue($balances, ''));
        self::assertFalse($policy->canContinue(['player-p1' => 0, 'player-p2' => 0, 'player-p3' => 0, 'bank' => 1000], ''));
    }

    public function testRotationOnlyChoosesABankerWhoCanCoverTheFundedRoster(): void
    {
        $setup = GameSetup::numbered(4, ['min-bet' => 5, 'rotate-bank' => true, 'bank-policy' => 'reserve_minimum_for_pending_seats']);
        $policy = new BankCoverage($setup, false);
        $balances = ['player-p1' => 29, 'player-p2' => 30, 'player-p3' => 20, 'player-p4' => 10];
        self::assertSame(['p2'], $policy->bankers($balances));
        self::assertTrue($policy->canContinue($balances, 'p1'));
        $balances['player-p2'] = 29;
        self::assertFalse($policy->canContinue($balances, 'p1'));
    }
}
