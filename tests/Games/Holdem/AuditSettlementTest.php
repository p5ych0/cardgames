<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Games\Holdem;

use InvalidArgumentException;
use P5ych0\CardGames\Game\GameCommand;
use P5ych0\CardGames\Game\GameRegistry;
use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Game\Session;
use P5ych0\CardGames\Games\Common\Cards;
use P5ych0\CardGames\Games\Holdem\HoldemModule;
use P5ych0\CardGames\Runtime\OrderedShuffle;
use P5ych0\CardGames\Runtime\RandomStream;
use P5ych0\CardGames\Runtime\ShuffleCatalog;
use PHPUnit\Framework\TestCase;

final class AuditSettlementTest extends TestCase
{
    public function testFoldBoundariesDoNotSplitTheSharedRoyalFlushPot(): void
    {
        [$registry, $game] = $this->royal();
        foreach ([['p4', 'raise', 5], ['p5', 'raise', 8], ['p1', 'call', 0],
            ['p2', 'fold', 0], ['p3', 'fold', 0], ['p4', 'fold', 0]] as [$actor, $action, $total]) {
            $this->actBoth($registry, $game, $actor, $action, $total);
        }
        for ($street = 0; $street < 3; ++$street) {
            $this->actBoth($registry, $game, 'p5', 'check');
            $this->actBoth($registry, $game, 'p1', 'check');
        }
        $state = $game->snapshot()['state']['state'];
        self::assertSame(['pot' => 0, 'player-p1' => 104, 'player-p2' => 99, 'player-p3' => 98, 'player-p4' => 95, 'player-p5' => 104], $state['chips']);
        self::assertSame([['amount' => 24, 'eligible' => ['p5', 'p1'], 'winners' => ['p5', 'p1'], 'refund' => false]], $state['history'][0]['pots']);
        self::assertSame(['p2' => 0, 'p3' => 0, 'p4' => 0, 'p5' => 12, 'p1' => 12], $state['history'][0]['awards']);
        $snapshot = $game->snapshot();
        $pot = $snapshot['state']['state']['history'][0]['pots'][0];
        $pot['amount'] = 12;
        $snapshot['state']['state']['history'][0]['pots'] = [$pot, $pot];
        $this->expectException(InvalidArgumentException::class);
        $registry->restore($snapshot);
    }

    public function testUncontestedHistoryAlsoRejectsForgedPotStructure(): void
    {
        $registry = new GameRegistry([new HoldemModule()]);
        $game = $registry->start('holdem', GameSetup::numbered(2, ['hands' => 1, 'dealer' => 'house', 'cut' => false]));
        $this->actBoth($registry, $game, 'p1', 'fold');
        $snapshot = $game->snapshot();
        $snapshot['state']['state']['history'][0]['pots'][0]['refund'] = true;
        $this->expectException(InvalidArgumentException::class);
        $registry->restore($snapshot);
    }

    public function testForgedFirstActorCannotRestoreEvenWhenBothActorsArePending(): void
    {
        $registry = new GameRegistry([new HoldemModule()]);
        $snapshot = $registry->start('holdem', GameSetup::numbered(2, ['dealer' => 'house', 'cut' => false]))->snapshot();
        self::assertSame('p1', $snapshot['state']['state']['actor']);
        $snapshot['state']['state']['actor'] = 'p2';
        $this->expectException(InvalidArgumentException::class);
        $registry->restore($snapshot);
    }

    private function actBoth(GameRegistry $registry, Session $game, string $actor, string $action, int $total = 0): void
    {
        $copy = $registry->restore($game->snapshot());
        $command = new GameCommand($actor, $action, $game->revision(), $action === 'raise' ? ['total' => $total] : []);
        $game->act($command);
        $copy->act($command);
        self::assertSame($game->snapshot(), $copy->snapshot());
    }

    /** @return array{GameRegistry, Session} */
    private function royal(): array
    {
        $board = $rest = [];
        foreach (Cards::pack(52) as $id => $card) {
            if (in_array($card->code, ['S+', 'SJ', 'SQ', 'SK', 'SA'], true)) {
                $board[$card->code] = $id;
            } else {
                $rest[] = $id;
            }
        }
        $holes = array_splice($rest, 0, 10);
        $order = [...$holes, array_shift($rest), $board['S+'], $board['SJ'], $board['SQ'],
            array_shift($rest), $board['SK'], array_shift($rest), $board['SA'], ...$rest];
        $catalog = new ShuffleCatalog(['scripted' => ['label' => 'Audit royal flush',
            'factory' => static fn (int $hand, RandomStream $random): OrderedShuffle => new OrderedShuffle($order)]]);
        $registry = new GameRegistry([new HoldemModule($catalog)]);
        $game = $registry->start('holdem', GameSetup::numbered(5, ['stack' => 100, 'small-blind' => 1, 'big-blind' => 2,
            'hands' => 1, 'dealer' => 'house', 'shuffle' => 'scripted', 'cut' => false]));

        return [$registry, $game];
    }
}
