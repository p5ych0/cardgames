<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Games\TwentyOne;

use InvalidArgumentException;
use P5ych0\CardGames\Game\GameCommand;
use P5ych0\CardGames\Tests\Support\DealScenario;
use P5ych0\CardGames\Game\GameRegistry;
use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Game\Session;
use P5ych0\CardGames\Game\Viewer;
use P5ych0\CardGames\Games\TwentyOne\HandValue;
use P5ych0\CardGames\Games\TwentyOne\TwentyOneModule;
use P5ych0\CardGames\Runtime\RandomStream;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BankingTest extends TestCase
{
    public static function tables(): array
    {
        return [[false, 2], [false, 6], [true, 1], [true, 7]];
    }

    #[DataProvider('tables')]
    public function testCompleteMatchesKeepChipsAndPhysicalCards(bool $blackjack, int $players): void
    {
        $registry = $this->registry($blackjack);
        $game = $registry->start($blackjack ? 'blackjack' : 'ochko', GameSetup::numbered($players, ['hands' => 3]));
        DealScenario::finish($game);
        $initial = $game->snapshot();
        $supply = array_sum($initial['state']['state']['chips']);
        for ($step = 0; $step < 400 && !$game->view(new Viewer())->status->isTerminal(); ++$step) {
            $game = DealScenario::finish($registry->restore($game->snapshot()));
            $snapshot = $game->snapshot();
            $s = $snapshot['state']['state'];
            $actor = $s['actor'];
            $actions = $game->view(new Viewer($actor))->actions;
            $args = [];
            if (isset($actions['next'])) {
                $action = 'next';
            } elseif (isset($actions['bet'])) {
                $action = 'bet';
                $args = ['amount' => 10];
            } elseif (isset($actions['decline'])) {
                $action = isset($actions['insure']) ? 'insure' : 'decline';
            } else {
                $zone = $s['phase'] === 'bank' ? 'dealer' : $s['hands'][$actor][$s['hand_index']]['zone'];
                $codes = array_map(static fn (int $id): string => $snapshot['state']['table']['deck']['cards'][$id]['code'], $snapshot['state']['table']['zones'][$zone]);
                $value = HandValue::of($codes, $blackjack, $snapshot['setup']['options']);
                $action = $value['total'] < 17 ? 'hit' : 'stand';
            }
            $game->act(new GameCommand($actor, $action, $snapshot['revision'], $args));
        }
        self::assertTrue($game->view(new Viewer())->status->isTerminal());
        self::assertSame($supply, array_sum($game->snapshot()['state']['state']['chips']));
        self::assertSame(0, $game->snapshot()['state']['state']['chips']['escrow']);
        self::assertSame($initial['state']['table']['deck']['physical_ids'], $game->snapshot()['state']['table']['deck']['physical_ids']);
    }

    public function testNaturalPaysThreeToTwoIncludingAnOddChipStake(): void
    {
        $game = $this->rig(true, ['SA', 'S9', 'HK', 'H7']);
        $game->act(new GameCommand('p1', 'bet', $game->revision(), ['amount' => 5]));
        self::assertTrue($game->view(new Viewer())->status->isTerminal());
        self::assertSame(2015, $game->snapshot()['state']['state']['chips']['player-p1']);
    }

    public function testInsuranceAgainstDealerBlackjackOffsetsTheMainLoss(): void
    {
        $game = $this->rig(true, ['S+', 'SA', 'H7', 'HK']);
        $game->act(new GameCommand('p1', 'bet', $game->revision(), ['amount' => 5]));
        self::assertSame('insurance', $game->snapshot()['state']['state']['phase']);
        self::assertStringNotContainsString('HK', implode(' ', $game->view(new Viewer())->lines));
        $game->act(new GameCommand('p1', 'insure', $game->revision()));
        self::assertTrue($game->view(new Viewer())->status->isTerminal());
        self::assertSame(2000, $game->snapshot()['state']['state']['chips']['player-p1']);
    }

    public function testSplitAcesReceiveOneCardAndCannotMakeNaturalBlackjack(): void
    {
        $game = $this->rig(true, ['SA', 'S9', 'HA', 'H8', 'C+', 'D9']);
        $game->act(new GameCommand('p1', 'bet', $game->revision(), ['amount' => 10]));
        $game->act(new GameCommand('p1', 'split', $game->revision()));
        self::assertTrue($game->view(new Viewer())->status->isTerminal());
        self::assertSame(2040, $game->snapshot()['state']['state']['chips']['player-p1']);
        self::assertSame([40, 40], $game->snapshot()['state']['state']['history'][0]['payouts']['p1']);
    }

    public function testDoubleDrawsExactlyOneCard(): void
    {
        $game = $this->rig(true, ['S5', 'S9', 'H6', 'H7', 'C+', 'D4']);
        $game->act(new GameCommand('p1', 'bet', $game->revision(), ['amount' => 10]));
        $game->act(new GameCommand('p1', 'double', $game->revision()));
        $s = $game->snapshot()['state']['state'];
        self::assertSame(2040, $s['chips']['player-p1']);
        self::assertCount(3, $s['history'][0]['hands']['p1'][0]['cards']);
    }

    public function testLateSurrenderLosesHalfTheStake(): void
    {
        $game = $this->rig(true, ['S+', 'S9', 'H6', 'H7']);
        $game->act(new GameCommand('p1', 'bet', $game->revision(), ['amount' => 5]));
        $game->act(new GameCommand('p1', 'surrender', $game->revision()));
        self::assertSame(1995, $game->snapshot()['state']['state']['chips']['player-p1']);
    }

    public function testOchkoGoldenAcesAndHumanBank(): void
    {
        $game = $this->rig(false, ['SA', 'S+', 'HA']);
        $game->act(new GameCommand('p2', 'bet', $game->revision(), ['amount' => 10]));
        self::assertStringNotContainsString('SA', implode(' ', $game->view(new Viewer('p1'))->lines));
        $game->act(new GameCommand('p2', 'hit', $game->revision()));
        self::assertSame('bank', $game->snapshot()['state']['state']['phase']);
        $game->act(new GameCommand('p1', 'stand', $game->revision()));
        self::assertSame(2020, $game->snapshot()['state']['state']['chips']['player-p2']);
        self::assertSame(1980, $game->snapshot()['state']['state']['chips']['player-p1']);
    }

    public function testUnsafeShoeSizeIsRejectedBeforePlay(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->registry(true)->start('blackjack', GameSetup::numbered(7, ['decks' => 1]));
    }

    public function testSoftSeventeenOptionChangesDealerPlayAndSettlement(): void
    {
        foreach ([false => 2020, true => 1980] as $hit => $balance) {
            $game = $this->rig(true, ['S+', 'SA', 'H8', 'H6', 'D4'], ['hit-soft-17' => (bool) $hit]);
            $game->act(new GameCommand('p1', 'bet', $game->revision(), ['amount' => 10]));
            $game->act(new GameCommand('p1', 'decline', $game->revision()));
            $game->act(new GameCommand('p1', 'stand', $game->revision()));
            self::assertSame($balance, $game->snapshot()['state']['state']['chips']['player-p1']);
            self::assertCount($hit ? 3 : 2, $game->snapshot()['state']['state']['history'][0]['dealer']);
        }
    }

    public function testFiniteBankCannotPromiseUnfundedSplitOrDouble(): void
    {
        $game = $this->rig(true, ['S8', 'S9', 'H8', 'H7'], ['bank' => 2]);
        $game->act(new GameCommand('p1', 'bet', $game->revision(), ['amount' => 1]));
        $actions = $game->view(new Viewer('p1'))->actions;
        self::assertArrayNotHasKey('split', $actions);
        self::assertArrayNotHasKey('double', $actions);
        self::assertSame(1, $game->snapshot()['state']['state']['chips']['bank']);
        self::assertSame(2004, array_sum($game->snapshot()['state']['state']['chips']));
    }

    public function testSitOutDoesNotDealOrMoveChips(): void
    {
        $game = $this->rig(false, []);
        $before = $game->snapshot()['state']['state']['chips'];
        $game->act(new GameCommand('p2', 'sit-out', $game->revision()));
        self::assertSame($before, $game->snapshot()['state']['state']['chips']);
        self::assertSame([], $game->snapshot()['state']['state']['history'][0]['dealer']);
        self::assertTrue($game->view(new Viewer())->status->isTerminal());
    }

    private function registry(bool $blackjack): GameRegistry
    {
        return new GameRegistry([new TwentyOneModule($blackjack)], randomFactory: static fn (): RandomStream => RandomStream::seeded('banking-match'));
    }

    private function rig(bool $blackjack, array $draws, array $options = []): Session
    {
        $registry = $this->registry($blackjack);
        $game = $registry->start($blackjack ? 'blackjack' : 'ochko', GameSetup::numbered($blackjack ? 1 : 2, [...$options, 'hands' => 1]));
        $snapshot = DealScenario::finish($game)->snapshot();
        $deck = &$snapshot['state']['table']['deck'];
        $chosen = [];
        foreach ($draws as $code) {
            foreach ($deck['cards'] as $id => $card) {
                if ($card['code'] === $code && !in_array($id, $chosen, true)) {
                    $chosen[] = $id;
                    break;
                }
            }
        }
        self::assertCount(count($draws), $chosen);
        $deck['stock'] = [...array_values(array_diff($deck['stock'], $chosen)), ...array_reverse($chosen)];

        return $registry->restore($snapshot);
    }
}
