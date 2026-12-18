<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Games\Holdem;

use InvalidArgumentException;
use P5ych0\CardGames\Game\GameCommand;
use P5ych0\CardGames\Game\GameRegistry;
use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Game\Viewer;
use P5ych0\CardGames\Games\Holdem\HoldemModule;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BettingCheckpointTest extends TestCase
{
    public static function changes(): array
    {
        return [['actor', 'p2'], ['round.to_call', 0], ['round.last_raise', 9],
            ['round.acted_at.p1', 10], ['round.street.p1', 6],
            ['actions', [['street' => 'preflop', 'actor' => 'p2', 'action' => 'check', 'total' => 0]]]];
    }

    #[DataProvider('changes')]
    public function testIndependentReplayRejectsForgedBettingFields(string $path, mixed $value): void
    {
        $registry = new GameRegistry([new HoldemModule()]);
        $game = $registry->start('holdem', GameSetup::numbered(2, ['dealer' => 'house', 'cut' => false]));
        $before = $game->snapshot();
        $bad = $before;
        $field = &$bad['state']['state'];
        foreach (explode('.', $path) as $key) {
            $field = &$field[$key];
        }
        $field = $value;
        try {
            $registry->restore($bad);
            self::fail('Forged betting state accepted.');
        } catch (InvalidArgumentException) {
            self::assertSame($before, $game->snapshot());
        }
        $restored = $registry->restore($before);
        foreach ([$game, $restored] as $copy) {
            $copy->act(new GameCommand('p1', 'call', $copy->revision()));
        }
        self::assertSame($game->snapshot(), $restored->snapshot());
    }

    public static function forcedBets(): array
    {
        return [[0], [95], [100]];
    }

    #[DataProvider('forcedBets')]
    public function testAnteAndShortBlindsCanContinueOrRunOutAfterRestore(int $ante): void
    {
        $registry = new GameRegistry([new HoldemModule()]);
        $game = $registry->start('holdem', GameSetup::numbered(3, [
            'dealer' => 'house', 'cut' => false, 'stack' => 100, 'ante' => $ante, 'hands' => 1,
        ]));
        $restored = $registry->restore($game->snapshot());
        for ($step = 0; $step < 30 && !$game->view(new Viewer())->status->isTerminal(); ++$step) {
            $actor = $game->snapshot()['state']['state']['actor'];
            $actions = $game->view(new Viewer($actor))->actions;
            $action = isset($actions['check']) ? 'check' : 'call';
            foreach ([$game, $restored] as $copy) {
                $copy->act(new GameCommand($actor, $action, $copy->revision()));
            }
            self::assertSame($game->snapshot(), $restored->snapshot());
        }
        self::assertTrue($game->view(new Viewer())->status->isTerminal());
        self::assertSame(300, array_sum($game->snapshot()['state']['state']['chips']));
    }
}
