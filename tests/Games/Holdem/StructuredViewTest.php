<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Games\Holdem;

use DomainException;
use P5ych0\CardGames\Game\ChipUnit;
use P5ych0\CardGames\Game\GameCommand;
use P5ych0\CardGames\Game\GameRegistry;
use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Game\Viewer;
use P5ych0\CardGames\Games\Common\Cards;
use P5ych0\CardGames\Games\Holdem\HoldemModule;
use P5ych0\CardGames\Tests\Support\OrderedCatalog;
use PHPUnit\Framework\TestCase;

final class StructuredViewTest extends TestCase
{
    public function testPersonalAndSpectatorProjectionsDoNotChangeStateOrExposeOtherHands(): void
    {
        $game = (new GameRegistry([new HoldemModule()]))->start('holdem', GameSetup::numbered(2, [
            'dealer' => 'house', 'cut' => false, 'stack' => 600, 'hands' => 1,
        ]));
        $before = $game->snapshot();
        $player = $game->view(new Viewer('p1'))->structured->toArray();
        $observer = $game->view(new Viewer())->structured->toArray();
        self::assertCount(2, $player['own_cards']);
        self::assertSame([], $observer['own_cards']);
        self::assertSame([], $observer['revealed_hands']);
        self::assertSame(15, $observer['pot']);
        self::assertSame(5, $player['call_amount']);
        self::assertSame(20, $player['minimum_raise_to']);
        self::assertNull($observer['minimum_raise_to']);
        self::assertSame($before, $game->snapshot());
        $game->act(new GameCommand('p1', 'fold', 0));
        $final = $game->settlement();
        self::assertSame(ChipUnit::Whole, $final->unit);
        self::assertSame(600, $final->players['p1']->initial);
        self::assertSame(595, $final->players['p1']->remaining);
        self::assertSame(605, $final->players['p2']->remaining);
        self::assertSame([], $game->view(new Viewer())->structured->toArray()['revealed_hands']);
    }

    public function testBustedPlayersCannotStartTheNextHand(): void
    {
        $catalog = OrderedCatalog::fromCodes(Cards::pack(52), ['SK', 'C3', 'SA', 'HK', 'D4', 'HA', 'C5', 'S2', 'H6', 'D8', 'C7', 'C9', 'D9', 'D+']);
        $registry = new GameRegistry([new HoldemModule($catalog)]);
        $game = $registry->start('holdem', GameSetup::numbered(3, ['dealer' => 'house', 'cut' => false, 'stack' => 100, 'hands' => 2]));
        foreach ([['p1', 'all-in'], ['p2', 'call'], ['p3', 'fold']] as [$actor, $action]) {
            $game->act(new GameCommand($actor, $action, $game->revision()));
        }
        $view = $game->view(new Viewer('p2'));
        self::assertSame('between', $view->phase);
        self::assertSame(['p1', 'p3'], $view->round->nextPlayers);
        self::assertTrue($view->round->requiresReady);
        self::assertSame([], $view->actions);
        $before = $game->snapshot();
        try {
            $game->act(new GameCommand('p2', 'next', $game->revision()));
            self::fail('A busted player restarted the hand.');
        } catch (DomainException) {
            self::assertSame($before, $game->snapshot());
        }
        self::assertSame($before, $registry->restore($before)->snapshot());
    }
}
