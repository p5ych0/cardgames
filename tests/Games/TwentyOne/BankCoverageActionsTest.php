<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Games\TwentyOne;

use DomainException;
use InvalidArgumentException;
use P5ych0\CardGames\Game\Viewer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BankCoverageActionsTest extends TestCase
{
    public static function additionalStakes(): array
    {
        return [['double'], ['split']];
    }

    #[DataProvider('additionalStakes')]
    public function testDoubleAndSplitUseOnlyRemainingFreeCoverage(string $action): void
    {
        [$registry, $game] = BankingScenario::start(['S8', 'H7', 'D6', 'C9', 'H8', 'S9', 'C7', 'D8', 'C2', 'C3'], 3, $this->options(60));
        for ($index = 0; $index < 3; ++$index) {
            BankingScenario::act($game, 'bet', ['amount' => 10]);
        }
        self::assertArrayHasKey($action, $game->view(new Viewer('p1'))->actions);
        $copy = $registry->restore($game->snapshot());
        BankingScenario::act($game, $action);
        BankingScenario::act($copy, $action);
        self::assertSame($game->snapshot(), $copy->snapshot());
        self::assertSame(10, $game->snapshot()['state']['state']['chips']['bank']);
        $actor = $game->snapshot()['state']['state']['actor'];
        self::assertArrayNotHasKey('double', $game->view(new Viewer($actor))->actions);
        BankingScenario::finish($game);
        self::assertSame($game->snapshot(), $registry->restore($game->snapshot())->snapshot());
    }

    public function testInsuranceCannotSpendCoverageAlreadyReservedByAnotherPlayer(): void
    {
        [$registry, $game] = BankingScenario::start(['S8', 'H7', 'D6', 'CA', 'H8', 'S9', 'C7', 'D8'], 3, $this->options(60));
        for ($index = 0; $index < 3; ++$index) {
            BankingScenario::act($game, 'bet', ['amount' => 10]);
        }
        self::assertArrayHasKey('insure', $game->view(new Viewer('p1'))->actions);
        BankingScenario::act($game, 'insure');
        self::assertSame(10, $game->snapshot()['state']['state']['chips']['bank']);
        $before = $game->snapshot();
        try {
            BankingScenario::act($game, 'insure');
            self::fail('Unavailable bank cover was spent twice.');
        } catch (DomainException) {
            self::assertSame($before, $game->snapshot());
        }
        self::assertSame($before, $registry->restore($before)->snapshot());
    }

    public function testLargerFirstComeWagerCannotBeRestoredAsAGuaranteedWager(): void
    {
        [$registry, $game] = BankingScenario::start([], 3, [...$this->options(45), 'bank-policy' => 'first_come']);
        BankingScenario::act($game, 'bet', ['amount' => 20]);
        $before = $game->snapshot();
        $bad = $before;
        $bad['setup']['options']['bank-policy'] = 'reserve_minimum_for_pending_seats';
        try {
            $registry->restore($bad);
            self::fail('An unfair historical stake became guaranteed.');
        } catch (InvalidArgumentException) {
            self::assertSame($before, $registry->restore($before)->snapshot());
        }
    }

    private function options(int $bank): array
    {
        return ['bank' => $bank, 'min-bet' => 10, 'max-bet' => 100, 'bank-policy' => 'reserve_minimum_for_pending_seats'];
    }
}
