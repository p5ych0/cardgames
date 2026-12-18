<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Game;

use InvalidArgumentException;
use P5ych0\CardGames\Game\GameRegistry;
use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Games\Holdem\HoldemModule;
use P5ych0\CardGames\Games\TwentyOne\TwentyOneModule;
use P5ych0\CardGames\Runtime\RandomStream;
use PHPUnit\Framework\TestCase;

final class ConfigurationValidationTest extends TestCase
{
    public function testConfigurationValidationDoesNotCreateOrConsumeARandomStream(): void
    {
        $calls = 0;
        $registry = new GameRegistry([new HoldemModule()], randomFactory: static function () use (&$calls): RandomStream {
            ++$calls;

            return RandomStream::seeded('validation');
        });
        $setup = $registry->validateSetup('holdem', GameSetup::numbered(2));
        self::assertSame(1000, $setup->options['stack']);
        self::assertSame(0, $calls);
        try {
            $registry->validateSetup('holdem', GameSetup::numbered(2, ['stack' => 5]));
            self::fail('Invalid blind coverage accepted.');
        } catch (InvalidArgumentException) {
            self::assertSame(0, $calls);
        }
        $registry->start('holdem', $setup);
        self::assertSame(1, $calls);
    }

    public function testSevenBlackjackSeatsNeedThreePacksForFourHandsEach(): void
    {
        $registry = new GameRegistry([new TwentyOneModule(true)]);
        $valid = $registry->validateSetup('blackjack', GameSetup::numbered(7, ['decks' => 3, 'max-split-hands' => 4]));
        self::assertCount(7, $valid->players);
        $this->expectException(InvalidArgumentException::class);
        $registry->validateSetup('blackjack', GameSetup::numbered(7, ['decks' => 2, 'max-split-hands' => 4]));
    }
}
