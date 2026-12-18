<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Games\Preferans;

use InvalidArgumentException;
use P5ych0\CardGames\Game\GameCommand;
use P5ych0\CardGames\Game\GameRegistry;
use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Game\Session;
use P5ych0\CardGames\Game\Viewer;
use P5ych0\CardGames\Games\Preferans\Auction;
use P5ych0\CardGames\Games\Preferans\PreferansModule;
use P5ych0\CardGames\Games\Preferans\PreferansScore;
use P5ych0\CardGames\Games\Preferans\Tricks;
use P5ych0\CardGames\Runtime\RandomStream;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PreferansTest extends TestCase
{
    public static function modes(): array
    {
        return [[false, '6S'], [true, '6S'], [false, 'misere'], [true, 'raspasy'], [false, 'half'], [true, 'unopposed'], [true, 'open']];
    }

    #[DataProvider('modes')]
    public function testFullAuctionsContractsAndExactRunningSettlement(bool $leningrad, string $mode): void
    {
        $registry = $this->registry($leningrad);
        $game = $registry->start($leningrad ? 'preferans-leningrad' : 'preferans-sochi', GameSetup::numbered(3, ['hands' => 2]));
        $physical = $game->snapshot()['state']['table']['deck']['physical_ids'];
        for ($step = 0; $step < 160 && !$game->view(new Viewer())->status->isTerminal(); ++$step) {
            $game = $registry->restore($game->snapshot());
            $this->step($game, $mode);
            $s = $game->snapshot()['state']['state'];
            self::assertSame(0, array_sum(array_column(PreferansScore::totals($s['ledger'], 20, $leningrad), 'numerator')));
        }
        self::assertTrue($game->view(new Viewer())->status->isTerminal());
        self::assertCount(2, $game->snapshot()['state']['state']['history']);
        self::assertSame($physical, $game->snapshot()['state']['table']['deck']['physical_ids']);
        self::assertNotNull($game->view(new Viewer())->result);
    }

    public function testUnanimousEarlySettlementAndRejectedVote(): void
    {
        $game = $this->registry()->start('preferans-sochi');
        while ($game->snapshot()['state']['state']['phase'] !== 'between') {
            $this->step($game, 'unopposed');
        }
        $this->act($game, 'p1', 'end');
        $this->act($game, 'p2', 'continue');
        self::assertSame([], $game->snapshot()['state']['state']['votes']);
        $this->act($game, 'p1', 'end');
        $this->act($game, 'p2', 'end');
        self::assertFalse($game->view(new Viewer())->status->isTerminal());
        $this->act($game, 'p3', 'end');
        self::assertTrue($game->view(new Viewer())->status->isTerminal());
        self::assertCount(1, $game->snapshot()['state']['state']['history']);
    }

    public function testEarlierHandCanHoldAnEqualBidAndMisereMustBeFirstCall(): void
    {
        $ids = ['a', 'b', 'c'];
        $bids = [['actor' => 'a', 'bid' => '6S'], ['actor' => 'b', 'bid' => '6C'], ['actor' => 'c', 'bid' => 'pass']];
        $auction = Auction::read($bids, $ids, 'a');
        $choices = Auction::choices($auction, $ids, 'a', 0);
        self::assertArrayHasKey('6C', $choices);
        self::assertArrayNotHasKey('misere', $choices);
        $bids[] = ['actor' => 'a', 'bid' => '6C'];
        $next = Auction::choices(Auction::read($bids, $ids, 'a'), $ids, 'a', 0);
        self::assertArrayNotHasKey('6C', $next);
        self::assertArrayHasKey('6D', $next);
    }

    public function testFollowSuitAndMandatoryTrump(): void
    {
        self::assertSame(['S7'], array_values(Tricks::legal(['S7', 'HA', 'CK'], ['p1' => 'SA'], '', 'H')));
        self::assertSame(['H7'], array_values(Tricks::legal(['H7', 'CK'], ['p1' => 'SA'], '', 'H')));
        self::assertSame(['H7', 'CK'], array_values(Tricks::legal(['H7', 'CK'], ['p1' => 'SA'], '', '')));
        self::assertSame(['D7'], array_values(Tricks::legal(['D7', 'SA'], [], 'D', '')));
    }

    public function testSecondRaspasyKittyCardRemainsHiddenUntilSecondTrick(): void
    {
        $game = $this->registry()->start('preferans-sochi');
        $this->step($game, 'raspasy');
        $this->step($game, 'raspasy');
        $this->act($game, 'p1', 'pass');
        $this->act($game, 'p2', 'pass');
        $this->act($game, 'p3', 'pass');
        $kitty = $game->snapshot()['state']['state']['kitty'];
        $public = implode(' ', $game->view(new Viewer())->lines);
        self::assertStringContainsString($kitty[0], $public);
        self::assertStringNotContainsString($kitty[1], $public);
    }

    public function testModifiedScoreCacheIsRejected(): void
    {
        $registry = $this->registry();
        $snapshot = $registry->start('preferans-sochi')->snapshot();
        ++$snapshot['state']['state']['ledger']['pool']['p1'];
        $this->expectException(InvalidArgumentException::class);
        $registry->restore($snapshot);
    }

    private function step(Session $game, string $mode): void
    {
        $s = $game->snapshot()['state']['state'];
        $actor = $s['actor'];
        $actions = $game->view(new Viewer($actor))->actions;
        $args = [];
        if ($s['phase'] === 'cut') {
            $action = 'cut';
            $args = ['count' => 4];
        } elseif ($s['phase'] === 'deal') {
            $action = 'deal';
        } elseif ($s['phase'] === 'auction') {
            $action = $mode !== 'raspasy' && $s['bids'] === [] ? 'bid' : 'pass';
            if ($action === 'bid') {
                $args = ['contract' => $mode === 'misere' ? 'misere' : '6S'];
            }
        } elseif (isset($actions['declare'])) {
            $action = 'declare';
            $args = ['contract' => $mode === 'misere' ? 'misere' : '6S',
                'discard' => array_slice(array_keys($actions['declare']->input->fields['discard']->choices), 0, 2)];
        } elseif (isset($actions['play'])) {
            $action = 'play';
            $args = ['card' => array_key_first($actions['play']->input->fields['card']->choices)];
        } elseif (isset($actions['next'])) {
            $action = 'next';
        } elseif (isset($actions['accept-half'])) {
            $action = 'accept-half';
        } elseif (isset($actions['open'])) {
            $action = 'open';
        } elseif ($mode === 'unopposed') {
            $action = 'pass';
        } elseif ($mode === 'half') {
            $action = isset($actions['half']) ? 'half' : 'pass';
        } elseif ($mode === 'open') {
            $action = in_array('whist', $s['whists'], true) ? 'pass' : 'whist';
        } else {
            $action = 'whist';
        }
        $this->act($game, $actor, $action, $args);
    }

    private function act(Session $game, string $actor, string $action, array $args = []): void
    {
        $game->act(new GameCommand($actor, $action, $game->snapshot()['revision'], $args));
    }

    private function registry(bool $leningrad = false): GameRegistry
    {
        return new GameRegistry([new PreferansModule($leningrad)], randomFactory: static fn (): RandomStream => RandomStream::seeded('preferans-match'));
    }
}
