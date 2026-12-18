<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Games\Holdem;

use P5ych0\CardGames\Game\GameCommand;
use P5ych0\CardGames\Game\GameRegistry;
use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Game\InitialStacks;
use P5ych0\CardGames\Game\Session;
use P5ych0\CardGames\Games\Common\Cards;
use P5ych0\CardGames\Games\Holdem\HoldemModule;
use P5ych0\CardGames\Runtime\OrderedShuffle;
use P5ych0\CardGames\Runtime\RandomStream;
use P5ych0\CardGames\Runtime\ShuffleCatalog;
use PHPUnit\Framework\Assert;

final readonly class AllocationScenario
{
    public GameRegistry $registry;

    public function __construct(string $prefix = '')
    {
        $byCode = [];
        foreach (Cards::pack(52) as $id => $card) {
            $byCode[$card->code] = $id;
        }
        $first = $prefix === '' ? [] : array_map(static fn (string $code): int => $byCode[$code], explode(' ', $prefix));
        $order = [...$first, ...array_values(array_diff(array_values($byCode), $first))];
        $catalog = new ShuffleCatalog(['scripted' => ['label' => 'Known allocation fixture',
            'factory' => static fn (int $hand, RandomStream $random): OrderedShuffle => new OrderedShuffle($order)]]);
        $this->registry = new GameRegistry([new HoldemModule($catalog)]);
    }

    public function start(array $amounts, array $options = []): Session
    {
        return $this->registry->start('holdem', GameSetup::numbered(count($amounts),
            array_replace(['dealer' => 'house', 'cut' => false, 'hands' => 4, 'shuffle' => 'scripted'], $options), new InitialStacks($amounts)));
    }

    public function act(Session $game, string $actor, string $action, array $arguments = []): void
    {
        $copy = $this->registry->restore($game->snapshot());
        $command = new GameCommand($actor, $action, $game->revision(), $arguments);
        $game->act($command);
        $copy->act($command);
        Assert::assertSame($game->snapshot(), $copy->snapshot());
        Assert::assertSame($game->setup->initialStacks->total, array_sum($game->snapshot()['state']['state']['chips']));
    }
}
