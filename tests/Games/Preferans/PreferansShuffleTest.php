<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Games\Preferans;

use DomainException;
use InvalidArgumentException;
use P5ych0\CardDeck\Shufflers\ShuffleStrategy;
use P5ych0\CardGames\Game\GameCommand;
use P5ych0\CardGames\Game\GameRegistry;
use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Game\Session;
use P5ych0\CardGames\Game\Viewer;
use P5ych0\CardGames\Games\Preferans\PreferansModule;
use P5ych0\CardGames\Runtime\OrderedShuffle;
use P5ych0\CardGames\Runtime\RandomStream;
use P5ych0\CardGames\Runtime\ShuffleCatalog;
use P5ych0\CardGames\Storage\JsonSessionStore;
use P5ych0\CardGames\Tests\Support\FilesystemTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class PreferansShuffleTest extends FilesystemTestCase
{
    public static function tables(): array
    {
        return [[2, false], [2, true], [3, false], [3, true], [4, false], [4, true]];
    }

    #[DataProvider('tables')]
    public function testEachDealerChoosesThenKeepsOrChangesTheirSavedPreference(int $players, bool $leningrad): void
    {
        $this->registry = PreferansScenario::registry($leningrad);
        $this->store = new JsonSessionStore($this->directory, $this->registry);
        $game = $this->registry->start(
            $leningrad ? 'preferans-leningrad' : 'preferans-sochi',
            GameSetup::numbered($players, ['hands' => 2 * $players + 1])
        );
        $this->store->create('table', $game);
        $types = ['uniform', 'riffle', 'overhand', 'hindu'];
        $choices = array_fill_keys(array_column($game->setup->players, 'id'), '');
        for ($deal = 0; $deal <= 2 * $players; ++$deal) {
            $dealer = PreferansScenario::state($game)['dealer'];
            $type = $deal === 2 * $players ? 'riffle' : $types[((int) substr($dealer, 1)) - 1];
            $action = $deal >= $players && $deal < 2 * $players ? 'keep-shuffle' : 'shuffle';
            $this->assertOfferedChoice($game, $dealer, $choices[$dealer]);
            $game = $this->store->update('table', static function (Session $session) use ($dealer, $action, $type): void {
                PreferansScenario::act($session, $dealer, $action, $action === 'shuffle' ? ['type' => $type] : []);
            });
            $choices[$dealer] = $type;
            self::assertSame($choices, PreferansScenario::state($game)['shuffle_choices']);
            self::assertSame($type, PreferansScenario::state($game)['shuffle_type']);
            $game = $this->finishHand($game);
            self::assertSame($type, PreferansScenario::state($game)['history'][$deal]['shuffle_type']);
            if ($deal < 2 * $players) {
                $game = $this->store->update('table', static function (Session $session): void {
                    PreferansScenario::act($session, 'p1', 'next');
                });
            }
        }
        self::assertSame($game->snapshot(), $this->store->load('table')->snapshot());
    }

    private function assertOfferedChoice(Session $game, string $dealer, string $previous): void
    {
        self::assertSame('shuffle', PreferansScenario::state($game)['phase']);
        $this->store = new JsonSessionStore($this->directory, $this->registry);
        $restored = $this->store->load('table');
        self::assertSame($game->snapshot(), $restored->snapshot());
        $actions = $restored->view(new Viewer($dealer))->actions;
        self::assertSame($previous !== '', isset($actions['keep-shuffle']));
        self::assertArrayHasKey('shuffle', $actions);
        self::assertSame([], $restored->view(new Viewer())->actions);
        foreach ($restored->setup->players as $player) {
            if ($player->id !== $dealer) {
                self::assertSame([], $restored->view(new Viewer($player->id))->actions);
            }
        }
        self::assertSame($game->snapshot(), $restored->snapshot());
    }

    private function finishHand(Session $game): Session
    {
        while (!in_array(PreferansScenario::state($game)['phase'], ['between', 'finished'], true)) {
            $game = $this->store->update('table', static function (Session $session): void {
                PreferansScenario::step($session);
            });
        }

        return $game;
    }

    public static function invalidCommands(): array
    {
        return [
            ['p1', 'shuffle', 0, ['type' => 'uniform']],
            ['p3', 'keep-shuffle', 0, []],
            ['p3', 'shuffle', 0, []],
            ['p3', 'shuffle', 0, ['type' => 'unknown']],
            ['p3', 'shuffle', 0, ['type' => ['uniform']]],
            ['p3', 'shuffle', 0, ['type' => 'uniform', 'extra' => true]],
            ['p3', 'shuffle', 1, ['type' => 'uniform']],
            ['p2', 'cut', 0, ['count' => 4]],
            ['p3', 'deal', 0, []],
        ];
    }

    #[DataProvider('invalidCommands')]
    public function testInvalidChoiceCannotChangeCardsPreferencesOrRandomness(string $actor, string $action, int $revision, array $input): void
    {
        $game = PreferansScenario::registry()->start('preferans-sochi');
        $before = $game->snapshot();
        self::assertSame(0, $before['random']['counter']);
        try {
            $game->act(new GameCommand($actor, $action, $revision, $input));
            self::fail('Invalid shuffle command accepted.');
        } catch (InvalidArgumentException|DomainException) {
            self::assertSame($before, $game->snapshot());
        }
    }

    public static function shuffleTypes(): array
    {
        return [['uniform'], ['riffle'], ['overhand'], ['hindu']];
    }

    #[DataProvider('shuffleTypes')]
    public function testRestoredChoiceReplaysExactlyAndCannotBeChangedAfterCutPhaseStarts(string $type): void
    {
        $registry = PreferansScenario::registry();
        $game = $registry->start('preferans-sochi');
        $resumed = $registry->restore($game->snapshot());
        PreferansScenario::act($game, 'p3', 'shuffle', ['type' => $type]);
        PreferansScenario::act($resumed, 'p3', 'shuffle', ['type' => $type]);
        self::assertSame($game->snapshot(), $resumed->snapshot());
        self::assertSame('p2', PreferansScenario::state($game)['actor']);
        $before = $game->snapshot();
        try {
            PreferansScenario::act($game, 'p3', 'shuffle', ['type' => 'uniform']);
            self::fail('A chosen shuffle cannot be changed while another player cuts.');
        } catch (DomainException) {
            self::assertSame($before, $game->snapshot());
        }
    }

    public function testCustomCatalogRestoresWithoutExecutingFactoryAndRejectsRemovedStrategy(): void
    {
        $calls = 0;
        $factory = static function (int $hand, RandomStream $random) use (&$calls): ShuffleStrategy {
            ++$calls;

            return new OrderedShuffle(range(0, 31));
        };
        $catalog = new ShuffleCatalog(['training' => ['label' => 'Exact training order', 'factory' => $factory]]);
        $registry = new GameRegistry([new PreferansModule(shufflers: $catalog)]);
        $game = $registry->start('preferans-sochi');
        PreferansScenario::act($game, 'p3', 'shuffle', ['type' => 'training']);
        self::assertSame($game->snapshot(), $registry->restore($game->snapshot())->snapshot());
        self::assertSame(1, $calls);
        $this->expectException(InvalidArgumentException::class);
        PreferansScenario::registry()->restore($game->snapshot());
    }

    public function testAmbiguousFactoryAndCatalogConfigurationIsRejected(): void
    {
        $factory = static fn (int $hand, RandomStream $random): ShuffleStrategy => new OrderedShuffle([]);
        $this->expectException(InvalidArgumentException::class);
        new PreferansModule(shuffleFactory: $factory, shufflers: new ShuffleCatalog());
    }
}
