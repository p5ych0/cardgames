<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Runtime;

use InvalidArgumentException;
use P5ych0\CardGames\Game\GameCommand;
use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Game\Viewer;
use P5ych0\CardGames\Runtime\TableRegistryFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TableRegistryFactoryTest extends TestCase
{
    public static function dealtProfiles(): array
    {
        return [['durak', 2], ['durak-transfer', 2], ['preferans-sochi', 3], ['preferans-leningrad', 3], ['ochko', 2]];
    }

    #[DataProvider('dealtProfiles')]
    public function testParticipantDealersOnlyOfferUniformAndRejectOldFriendlyChoices(string $profile, int $count): void
    {
        $factory = $this->factory();
        $secure = $factory->create($profile, ['uniform'], true, false);
        $game = $secure->start($profile, GameSetup::numbered($count));
        $actor = $game->snapshot()['state']['state']['actor'];
        self::assertSame(['uniform'], array_keys($game->view(new Viewer($actor))->actions['shuffle']->input->fields['type']->choices));
        $before = $game->snapshot();
        try {
            $game->act(new GameCommand($actor, 'shuffle', $game->revision(), ['type' => 'hindu']));
            self::fail('Protected shuffle changed.');
        } catch (InvalidArgumentException) {
            self::assertSame($before, $game->snapshot());
        }
        $friendly = $factory->create($profile, ['uniform', 'hindu'], false, false)->start($profile, GameSetup::numbered($count));
        $actor = $friendly->snapshot()['state']['state']['actor'];
        $friendly->act(new GameCommand($actor, 'shuffle', $friendly->revision(), ['type' => 'hindu']));
        $this->expectException(InvalidArgumentException::class);
        $secure->restore($friendly->snapshot());
    }

    public static function automaticProfiles(): array
    {
        return [['holdem', 2], ['blackjack', 1]];
    }

    #[DataProvider('automaticProfiles')]
    public function testAutomaticDealerPolicyAndPrivateRandomnessPersistAcrossRestore(string $profile, int $count): void
    {
        $factory = $this->factory();
        $registry = $factory->create($profile, ['uniform'], false, true);
        $setup = GameSetup::numbered($count, $factory->required($profile, true));
        $first = $registry->start($profile, $setup);
        $second = $registry->start($profile, $setup);
        self::assertNotSame($first->snapshot()['random']['key'], $second->snapshot()['random']['key']);
        self::assertSame($first->snapshot(), $registry->restore($first->snapshot())->snapshot());
        self::assertSame('uniform', $first->snapshot()['state']['dealer']['rounds'][0]['shuffle']);
        $bad = $first->snapshot();
        $bad['setup']['options']['cut'] = true;
        $this->expectException(InvalidArgumentException::class);
        $registry->restore($bad);
    }

    public static function forbiddenPolicies(): array
    {
        return [[true, false, ['hindu']], [false, true, ['uniform', 'hindu']], [true, true, []]];
    }

    #[DataProvider('forbiddenPolicies')]
    public function testEitherCompetitiveOrFundedModeRejectsPhysicalShuffleCatalogs(bool $competitive, bool $funded, array $allowed): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->factory()->create('holdem', $allowed, $competitive, $funded);
    }

    public function testClientOptionsCannotSupplyRandomnessOrFactories(): void
    {
        $factory = $this->factory();
        $registry = $factory->create('holdem', ['uniform'], true, false);
        $options = $factory->required('holdem', true);
        $options['seed'] = 'client-seed';
        $this->expectException(InvalidArgumentException::class);
        $registry->start('holdem', GameSetup::numbered(2, $options));
    }

    #[DataProvider('automaticProfiles')]
    public function testFriendlyCatalogCanContainOnlyOneNonuniformStrategy(string $profile, int $count): void
    {
        $factory = $this->factory();
        $friendly = $factory->create($profile, ['hindu'], false, false);
        $options = ['cut' => false];
        if ($profile === 'holdem') {
            $options['dealer'] = 'house';
        }
        $game = $friendly->start($profile, GameSetup::numbered($count, $options));
        self::assertSame('hindu', $game->snapshot()['state']['dealer']['rounds'][0]['shuffle']);
        self::assertSame($game->snapshot(), $friendly->restore($game->snapshot())->snapshot());
        $bad = $game->snapshot();
        $bad['setup']['options']['shuffle'] = 'uniform';
        $secure = $factory->create($profile, ['uniform'], true, false);
        $this->expectException(InvalidArgumentException::class);
        $secure->restore($bad);
    }

    private function factory(): TableRegistryFactory
    {
        return require dirname(__DIR__, 2) . '/config/tables.php';
    }
}
