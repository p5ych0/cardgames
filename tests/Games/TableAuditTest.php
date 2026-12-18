<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Games;

use InvalidArgumentException;
use P5ych0\CardGames\Game\GameCommand;
use P5ych0\CardGames\Game\GameRegistry;
use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Game\Viewer;
use P5ych0\CardGames\Games\Durak\DurakModule;
use P5ych0\CardGames\Games\Holdem\HoldemModule;
use P5ych0\CardGames\Games\Holdem\Pots;
use P5ych0\CardGames\Games\TwentyOne\BankingValidation;
use P5ych0\CardGames\Games\TwentyOne\TwentyOneModule;
use P5ych0\CardGames\Tests\Games\Preferans\PreferansScenario;
use P5ych0\CardGames\Tests\Support\DealScenario;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TableAuditTest extends TestCase
{
    public function testFoldedMoneyDoesNotCreateExtraOddChipsInASingleTiedPot(): void
    {
        $same = [8, 14, 0, 0, 0, 0];
        $result = Pots::settle(
            ['p1' => 8, 'p2' => 1, 'p3' => 2, 'p4' => 5, 'p5' => 8],
            ['p1' => $same, 'p5' => $same],
            ['p2', 'p3', 'p4', 'p5', 'p1'],
        );

        self::assertSame(24, array_sum($result['awards']));
        self::assertSame(12, $result['awards']['p5']);
        self::assertSame(12, $result['awards']['p1']);
    }

    public function testHoldemRejectsPriceBelowBothPostedBlinds(): void
    {
        $registry = new GameRegistry([new HoldemModule()]);
        $game = $registry->start('holdem', GameSetup::numbered(2, ['dealer' => 'house', 'cut' => false]));
        $state = $game->snapshot();
        self::assertSame(['p1' => 5, 'p2' => 10], $state['state']['state']['round']['street']);
        self::assertArrayHasKey('call', $game->view(new Viewer('p1'))->actions);

        $state['state']['state']['round']['to_call'] = 0;
        $this->expectException(InvalidArgumentException::class);
        $registry->restore($state);
    }

    public function testClosedDefenceStaysHiddenUntilModeSelection(): void
    {
        $registry = PreferansScenario::registry();
        $game = $registry->start('preferans-sochi');
        PreferansScenario::deal($game);
        for ($i = 0; $i < 4; ++$i) {
            PreferansScenario::step($game);
        }

        $state = $game->snapshot();
        self::assertSame('whist', $state['state']['state']['phase']);
        self::assertFalse($state['state']['state']['open']);
        $state['state']['state']['open'] = true;
        $this->expectException(InvalidArgumentException::class);
        $registry->restore($state);
    }

    public function testHistoricalCutMustMatchDealerLog(): void
    {
        $registry = PreferansScenario::registry();
        $game = $registry->start('preferans-sochi');
        for ($i = 0; $i < 16 && PreferansScenario::state($game)['hand'] === 1; ++$i) {
            PreferansScenario::step($game, 'unopposed');
        }
        $state = $game->snapshot();
        self::assertSame(2, $state['state']['state']['hand']);
        self::assertSame(4, $state['state']['dealer']['rounds'][0]['cut']);
        $state['state']['state']['history'][0]['cut'] = 5;
        $this->expectException(InvalidArgumentException::class);
        $registry->restore($state);
    }

    public function testDurakMustKeepTheExposedTrumpAtTheBottomWhileStockExists(): void
    {
        $registry = new GameRegistry([new DurakModule()]);
        $game = DealScenario::finish($registry->start('durak'));
        $state = $game->snapshot();
        $deck = $state['state']['table']['deck'];
        $actual = $state['state']['state']['trump_card'];
        self::assertSame($actual, $deck['cards'][$deck['stock'][0]]['code']);
        $state['state']['state']['trump_card'] = $actual[0] . ($actual[1] === 'A' ? 'K' : 'A');
        $this->expectException(InvalidArgumentException::class);
        $registry->restore($state);
    }

    public function testDoubleCannotMaskAnInitialWagerBelowTheMinimum(): void
    {
        $hand = [
            'zone' => 'hand-p1-0', 'bet' => 20, 'cover' => 25, 'doubled' => true,
            'split' => false, 'aces' => false, 'status' => 'stand', 'cards' => ['S5', 'H6', 'C9'],
        ];
        $record = ['dealer' => ['D+', 'C8'], 'hands' => ['p1' => [$hand]], 'insurance' => []];
        $options = [
            'min-bet' => 10, 'max-bet' => 100, 'double-after-split' => true,
            'hit-soft-17' => false, 'insurance' => false, 'surrender' => false,
        ];
        // This checks the helper responsible for deriving the base wager in half chips.
        $this->expectException(InvalidArgumentException::class);
        BankingValidation::hands($record, true, $options, true, true);
    }

    public function testFiniteBankMaySkipEverySeatAfterTheFirst(): void
    {
        $registry = new GameRegistry([new TwentyOneModule(blackjack: true)]);
        $game = $registry->start('blackjack', GameSetup::numbered(3, [
            'min-bet' => 10, 'max-bet' => 10, 'stack' => 100, 'bank' => 15, 'cut' => false,
        ]));
        $game->act(new GameCommand('p1', 'bet', $game->revision(), ['amount' => 10]));
        $state = $game->snapshot()['state']['state'];
        self::assertCount(1, $state['hands']['p1']);
        self::assertSame([], $state['hands']['p2']);
        self::assertSame([], $state['hands']['p3']);
        self::assertNotSame('betting', $state['phase']);
    }

    public static function invalidSetups(): iterable
    {
        yield 'equal blinds' => ['holdem', 2, ['small-blind' => 10, 'big-blind' => 10]];
        yield 'stack below BB' => ['holdem', 2, ['stack' => 9, 'big-blind' => 10]];
        yield 'reversed stakes' => ['blackjack', 2, ['min-bet' => 11, 'max-bet' => 10]];
        yield 'uncovered base bet' => ['blackjack', 2, ['bank' => 14, 'min-bet' => 10]];
        yield 'unsupported buy-in' => ['holdem', 2, ['min-buy-in' => 400]];
        yield 'unsupported player range' => ['holdem', 2, ['min-players' => 2, 'max-players' => 6]];
    }

    #[DataProvider('invalidSetups')]
    public function testUnsupportedSessionSetupsAreRejected(string $id, int $players, array $options): void
    {
        $registry = new GameRegistry([new HoldemModule(), new TwentyOneModule(blackjack: true)]);
        $setup = GameSetup::numbered($players, $options);
        $this->expectException(InvalidArgumentException::class);
        $registry->start($id, $setup);
    }
}
