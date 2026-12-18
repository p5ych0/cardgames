<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Games\Holdem;

use InvalidArgumentException;
use P5ych0\CardGames\Components\ChipLedger;
use P5ych0\CardGames\Game\GameRegistry;
use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Game\InitialStacks;
use P5ych0\CardGames\Game\Player;
use P5ych0\CardGames\Games\Holdem\HoldemModule;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AllocationValidationTest extends TestCase
{
    public function testSetupDetachesCallerOwnedRosterAndOptionReferences(): void
    {
        $player = new Player('p1', 'One');
        $stack = 600;
        $setup = new GameSetup([&$player, new Player('p2', 'Two')], ['stack' => &$stack]);
        $player = new Player('other', 'Replacement');
        $stack = 1;
        self::assertSame('p1', $setup->players[0]->id);
        self::assertSame(600, $setup->options['stack']);
    }

    public function testDefaultScalarDoesNotOverrideTypedAllocationAndReferencesAreDetached(): void
    {
        $first = 400;
        $amounts = new InitialStacks(['p2' => 750, 'p1' => &$first]);
        $first = 1;
        $registry = new GameRegistry([new HoldemModule()]);
        $game = $registry->start('holdem', GameSetup::numbered(2, [], $amounts));
        self::assertArrayNotHasKey('stack', $game->setup->options);
        self::assertSame(['p1' => 400, 'p2' => 750], $game->setup->initialStacks->amounts);
        self::assertSame($game->snapshot(), $registry->restore($game->snapshot())->snapshot());
        $equal = $registry->start('holdem', GameSetup::numbered(2, ['stack' => 600]));
        self::assertSame(['p1' => 600, 'p2' => 600], $equal->setup->initialStacks->amounts);
        self::assertSame(600, $equal->setup->options['stack']);
    }

    public static function invalidAllocations(): array
    {
        return [[[], []], [['p1' => 400], []], [['p1' => 400, 'p2' => 750, 'p3' => 1000], []],
            [['p1' => 9, 'p2' => 750], []], [['p1' => 0, 'p2' => 750], []], [['p1' => '400', 'p2' => 750], []],
            [['p1' => PHP_INT_MAX, 'p2' => 1], []], [['p1' => ChipLedger::MAX_SUPPLY, 'p2' => 1], []],
            [['p1' => 400, 'p2' => 750], ['stack' => 1000]], [['p1' => -1, 'p2' => 750], []]];
    }

    #[DataProvider('invalidAllocations')]
    public function testInvalidAllocationIsRejectedBeforeGameCreation(array $amounts, array $options): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new GameRegistry([new HoldemModule()]))->start('holdem', GameSetup::numbered(2, $options, new InitialStacks($amounts)));
    }

    public static function corruptions(): array
    {
        return [[null], [['p1' => 400]], [['p1' => 401, 'p2' => 750]], [['p1' => 400, 'p2' => 750, 'extra' => 1000]]];
    }

    #[DataProvider('corruptions')]
    public function testChangedSavedAllocationCannotRewriteHistory(?array $amounts): void
    {
        $s = new AllocationScenario();
        $saved = $s->start(['p1' => 400, 'p2' => 750])->snapshot();
        $saved['setup']['initial_stacks'] = $amounts;
        $this->expectException(InvalidArgumentException::class);
        $s->registry->restore($saved);
    }

    public function testUnsupportedModelCannotSilentlyIgnoreAllocation(): void
    {
        $registry = require dirname(__DIR__, 3) . '/config/games.php';
        $this->expectException(InvalidArgumentException::class);
        $registry->start('durak', GameSetup::numbered(2, [], new InitialStacks(['p1' => 400, 'p2' => 400])));
    }
}
