<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Games\TwentyOne;

use InvalidArgumentException;
use P5ych0\CardGames\Game\GameCommand;
use P5ych0\CardGames\Game\GameRegistry;
use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Game\Session;
use P5ych0\CardGames\Game\Viewer;
use P5ych0\CardGames\Games\TwentyOne\TwentyOneModule;
use P5ych0\CardGames\Runtime\RandomStream;
use P5ych0\CardGames\Tests\Support\DealScenario;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BankingShoeTest extends TestCase
{
    public function testShoeContinuesWithoutShuffleOrAnotherCutAndRestoresPhysicalDiscards(): void
    {
        [$registry, $game] = $this->game();
        $this->finishRound($game);
        $before = $game->snapshot();
        $this->act($game, 'next');
        $after = $game->snapshot();
        self::assertSame('betting', $after['state']['state']['phase']);
        self::assertSame($before['random'], $after['random']);
        self::assertSame($before['state']['dealer'], $after['state']['dealer']);
        self::assertSame($before['state']['table']['deck']['stock'], $after['state']['table']['deck']['stock']);
        $used = array_merge(...array_values($before['state']['table']['zones']));
        self::assertSame($used, $after['state']['table']['deck']['discarded']);
        $game = $registry->restore($after);
        $this->finishRound($game);
        $history = $game->snapshot()['state']['state']['history'];
        self::assertSame(1, $history[1]['shoe']);
        self::assertSame([], array_intersect($used, array_merge(...array_values($history[1]['physical']))));
        self::assertSame($game->snapshot(), $registry->restore($game->snapshot())->snapshot());
    }

    public function testCutCardFinishesCurrentRoundThenShufflesAndRotatesCutter(): void
    {
        [$registry, $game] = $this->game(['penetration' => 1], 2);
        $this->finishRound($game);
        self::assertCount(1, $game->snapshot()['state']['dealer']['rounds']);
        $this->act($game, 'next');
        $after = $game->snapshot();
        self::assertSame('cut', $after['state']['state']['phase']);
        self::assertSame('p2', $after['state']['state']['actor']);
        self::assertCount(2, $after['state']['dealer']['rounds']);
        self::assertSame([], $after['state']['table']['deck']['discarded']);
        self::assertCount(52, $after['state']['table']['deck']['stock']);
        self::assertSame($after, $registry->restore($after)->snapshot());
    }

    public function testEmptyRoundDoesNotConsumeShoeOrForceCut(): void
    {
        [, $game] = $this->game();
        $before = $game->snapshot();
        $this->act($game, 'sit-out');
        $this->act($game, 'next');
        self::assertSame($before['state']['table'], $game->snapshot()['state']['table']);
        self::assertSame($before['random'], $game->snapshot()['random']);
    }

    public function testCapacityReserveReshufflesBeforeAnUnsafeRoundEvenBeforeCutCard(): void
    {
        [$registry, $game] = $this->game(['penetration' => 95, 'hands' => 50, 'max-split-hands' => 4, 'cut' => false]);
        for ($round = 0; $round < 49; ++$round) {
            $this->finishRound($game);
            $before = $game->snapshot()['state']['table']['deck'];
            $this->act($game, 'next');
            if (count($game->snapshot()['state']['dealer']['rounds']) === 2) {
                self::assertGreaterThan(3, count($before['stock']));
                self::assertCount(52, $game->snapshot()['state']['table']['deck']['stock']);
                self::assertSame($game->snapshot(), $registry->restore($game->snapshot())->snapshot());

                return;
            }
        }
        self::fail('The shoe never reached its safety reserve.');
    }

    public static function malformed(): array
    {
        return [['shoe'], ['physical'], ['discarded']];
    }

    #[DataProvider('malformed')]
    public function testInconsistentShoeHistoryOrPhysicalOwnershipIsRejected(string $part): void
    {
        [$registry, $game] = $this->game();
        $this->finishRound($game);
        $this->act($game, 'next');
        $snapshot = $game->snapshot();
        if ($part === 'shoe') {
            $snapshot['state']['state']['history'][0]['shoe'] = 2;
        } elseif ($part === 'physical') {
            $snapshot['state']['state']['history'][0]['physical']['dealer'][0] = 999;
        } else {
            $id = array_pop($snapshot['state']['table']['deck']['discarded']);
            $snapshot['state']['table']['deck']['stock'][] = $id;
        }
        $this->expectException(InvalidArgumentException::class);
        $registry->restore($snapshot);
    }

    /** @return array{GameRegistry, Session} */
    private function game(array $options = [], int $players = 1): array
    {
        $registry = new GameRegistry([new TwentyOneModule(true)], randomFactory: static fn (): RandomStream => RandomStream::seeded('shoe'));
        $game = $registry->start('blackjack', GameSetup::numbered($players, ['hands' => 3, 'decks' => 1, 'max-split-hands' => 1, ...$options]));

        return [$registry, DealScenario::finish($game)];
    }

    private function finishRound(Session $game): void
    {
        while (!in_array($game->snapshot()['state']['state']['phase'], ['between', 'finished'], true)) {
            $actor = $game->snapshot()['state']['state']['actor'];
            $actions = $game->view(new Viewer($actor))->actions;
            $action = isset($actions['bet']) ? 'bet' : (isset($actions['decline']) ? 'decline' : 'stand');
            $game->act(new GameCommand($actor, $action, $game->revision(), $action === 'bet' ? ['amount' => 1] : []));
        }
    }

    private function act(Session $game, string $action): void
    {
        $game->act(new GameCommand('p1', $action, $game->revision()));
    }
}
