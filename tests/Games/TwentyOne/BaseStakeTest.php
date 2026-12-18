<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Games\TwentyOne;

use InvalidArgumentException;
use P5ych0\CardGames\Game\GameCommand;
use P5ych0\CardGames\Game\GameRegistry;
use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Game\Session;
use P5ych0\CardGames\Games\TwentyOne\BankingValidation;
use P5ych0\CardGames\Games\TwentyOne\TwentyOneModule;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BaseStakeTest extends TestCase
{
    public function testRaisedMinimumCannotHideAnIllegalBaseInACompletedDouble(): void
    {
        [$registry, $game] = $this->doubled(5, 5, 100);
        $snapshot = $game->snapshot();
        self::assertSame(20, $snapshot['state']['state']['hands']['p1'][0]['bet']);
        self::assertSame(25, $snapshot['state']['state']['hands']['p1'][0]['cover']);
        self::assertSame($snapshot, $registry->restore($snapshot)->snapshot());
        $snapshot['setup']['options']['min-bet'] = 10;
        $this->expectException(InvalidArgumentException::class);
        $registry->restore($snapshot);
    }

    public static function legalBases(): array
    {
        return [[10], [100]];
    }

    #[DataProvider('legalBases')]
    public function testExactMinimumAndMaximumCanDoubleAndResume(int $base): void
    {
        [$registry, $game] = $this->doubled($base, 10, 100);
        self::assertSame($game->snapshot(), $registry->restore($game->snapshot())->snapshot());
        self::assertSame(4 * $base, $game->snapshot()['state']['state']['hands']['p1'][0]['bet']);
    }

    public static function malformedBases(): array
    {
        return [[21, true], [22, true], [20, true], [404, true], [21, false]];
    }

    #[DataProvider('malformedBases')]
    public function testBaseMustBeDivisibleAndInsideBothBounds(int $bet, bool $doubled): void
    {
        $this->expectException(InvalidArgumentException::class);
        BankingValidation::baseStake(['bet' => $bet, 'doubled' => $doubled], ['min-bet' => 10, 'max-bet' => 100]);
    }

    /** @return array{GameRegistry, Session} */
    private function doubled(int $base, int $minimum, int $maximum): array
    {
        $registry = new GameRegistry([new TwentyOneModule(true)]);
        $game = $registry->start('blackjack', GameSetup::numbered(1, ['cut' => false, 'hands' => 1,
            'min-bet' => $minimum, 'max-bet' => $maximum, 'stack' => 1000, 'bank' => 10000]));
        $snapshot = $game->snapshot();
        $deck = &$snapshot['state']['table']['deck'];
        $ids = [];
        foreach (['S5', 'D+', 'H6', 'C8', 'C9'] as $code) {
            $ids[] = array_key_first(array_filter($deck['cards'], static fn (array $card): bool => $card['code'] === $code));
        }
        $deck['stock'] = [...array_values(array_diff($deck['stock'], $ids)), ...array_reverse($ids)];
        $game = $registry->restore($snapshot);
        $game->act(new GameCommand('p1', 'bet', $game->revision(), ['amount' => $base]));
        $copy = $registry->restore($game->snapshot());
        $command = new GameCommand('p1', 'double', $game->revision());
        $game->act($command);
        $copy->act($command);
        self::assertSame($game->snapshot(), $copy->snapshot());

        return [$registry, $game];
    }
}
