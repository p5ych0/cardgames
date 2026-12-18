<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Games;

use DomainException;
use InvalidArgumentException;
use P5ych0\CardGames\Console\TextRenderer;
use P5ych0\CardGames\Game\GameCommand;
use P5ych0\CardGames\Game\GameRegistry;
use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Game\GameStatus;
use P5ych0\CardGames\Game\Viewer;
use P5ych0\CardGames\Runtime\RandomStream;
use P5ych0\CardGames\Tests\Fixtures\DraftModule;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DraftConformanceTest extends TestCase
{
    private function registry(): GameRegistry
    {
        return new GameRegistry([new DraftModule()], randomFactory: static fn (): RandomStream => RandomStream::seeded('draft'));
    }

    #[DataProvider('unsupportedSetups')]
    public function testPlayerAndPackRulesAreValidatedBeforeRandomness(int $players, int $packs): void
    {
        $calls = 0;
        $registry = new GameRegistry([new DraftModule()], randomFactory: static function () use (&$calls): RandomStream {
            ++$calls;

            return RandomStream::seeded('unused');
        });
        try {
            $registry->start('draft', GameSetup::numbered($players, ['packs' => $packs]));
            self::fail('Invalid model setup accepted.');
        } catch (InvalidArgumentException) {
            self::assertSame(0, $calls);
        }
    }

    public static function unsupportedSetups(): array
    {
        return [[1, 2], [3, 2], [5, 2], [4, 1]];
    }

    public function testCustomRepeatedPacksUnequalDealAndHiddenSlotSelection(): void
    {
        $session = $this->registry()->start('draft', GameSetup::numbered(4));
        $state = $session->snapshot()['state']['table'];
        self::assertSame([2, 1, 1, 1], array_map('count', array_values($state['hands'])));
        self::assertSame(['seed' => 2, 'water' => 2, 'sun' => 2], array_count_values(array_column($state['main']['cards'], 'code')));
        self::assertCount(6, array_unique($state['main']['physical_ids']));
        $view = $session->view(new Viewer('p1'));
        self::assertSame(['slot1' => 'Unknown card 1', 'slot2' => 'Unknown card 2'], $view->action('choose')->input->fields['slot']->choices);
        $output = (new TextRenderer())->render($view, 0);
        self::assertStringNotContainsString('p1 visible:', $output);
        self::assertStringContainsString('p2 visible:', $output);
        foreach ($state['main']['physical_ids'] as $physicalId) {
            self::assertStringNotContainsString($physicalId, $output);
        }
        self::assertSame(['Round: 1', 'Committed: 0/4'], $session->view(new Viewer())->lines);
        $session->act(new GameCommand('p4', 'choose', 0, ['slot' => 'slot1']));
        self::assertSame([], $session->view(new Viewer('p4'))->actions);
        self::assertSame(GameStatus::Waiting, $session->view(new Viewer('p4'))->status);
        self::assertArrayHasKey('choose', $session->view(new Viewer('p2'))->actions);
        self::assertStringNotContainsString('revealed:', (new TextRenderer())->render($session->view(new Viewer('p2')), 1));
        try {
            $session->act(new GameCommand('p4', 'choose', 1, ['slot' => 'slot1']));
            self::fail('Participant committed twice.');
        } catch (DomainException) {
            self::assertSame(1, $session->revision());
        }
    }

    #[DataProvider('shuffles')]
    public function testAddTransferAndCheckpointPreserveIdentityThroughNextRound(string $shuffle): void
    {
        $registry = $this->registry();
        $session = $registry->start('draft');
        $before = $session->snapshot()['state']['table'];
        $session->act(new GameCommand('p1', 'supply', 0));
        $supplied = $session->snapshot()['state']['table'];
        $transferred = array_values(array_diff($before['reserve']['physical_ids'], $supplied['reserve']['physical_ids']));
        self::assertCount(1, $transferred);
        self::assertContains($transferred[0], $supplied['main']['physical_ids']);
        self::assertCount(8, $supplied['main']['physical_ids']);
        self::assertSame('event', $supplied['main']['cards'][7]['code']);
        self::assertSame($before['hands'], $supplied['hands']);
        $session->act(new GameCommand('p2', 'choose', 1, ['slot' => 'slot1']));
        $saved = $session->snapshot();
        $copy = $registry->restore(json_decode(json_encode($saved, JSON_THROW_ON_ERROR), true, 64, JSON_THROW_ON_ERROR));
        foreach ([['p1', 'choose', ['slot' => 'slot2']], ['p2', 'next', ['shuffle' => $shuffle]],
            ['p1', 'choose', ['slot' => 'slot1']], ['p2', 'choose', ['slot' => 'slot1']]] as [$actor, $action, $values]) {
            $session->act(new GameCommand($actor, $action, $session->revision(), $values));
            $copy->act(new GameCommand($actor, $action, $copy->revision(), $values));
            self::assertSame($session->snapshot(), $copy->snapshot());
        }
        $view = $copy->view(new Viewer());
        self::assertSame(GameStatus::Finished, $view->status);
        self::assertSame(['p1', 'p2'], $view->result->winners);
        self::assertSame('crew', $view->scores[0]->subject);
        self::assertSame(2, $view->scores[0]->components['Rounds']->numerator);
        self::assertSame($supplied['main']['physical_ids'], $copy->snapshot()['state']['table']['main']['physical_ids']);
        if ($shuffle === 'reverse') {
            self::assertSame($saved['random'], $copy->snapshot()['random']);
        } else {
            self::assertGreaterThan($saved['random']['counter'], $copy->snapshot()['random']['counter']);
        }
    }

    public static function shuffles(): array
    {
        return [['stream'], ['reverse']];
    }

    #[DataProvider('invalidTables')]
    public function testRestoreValidatesZonesCatalogCommitmentsAndCrossDeckOwnership(string $fault): void
    {
        $registry = $this->registry();
        $state = $registry->start('draft')->snapshot();
        if ($fault === 'duplicate-identity') {
            $state['state']['table']['reserve']['physical_ids'][0] = $state['state']['table']['main']['physical_ids'][0];
        } elseif ($fault === 'catalog') {
            $state['state']['table']['main']['cards'][0]['name'] = 'Forged card';
        } elseif ($fault === 'ownership') {
            $state['state']['table']['hands']['p2'] = [$state['state']['table']['hands']['p1'][0]];
        } elseif ($fault === 'actor') {
            $state['state']['commitments']['outsider'] = 'slot1';
        } else {
            $state['state']['commitments']['p1'] = 'slot99';
        }
        $this->expectException(InvalidArgumentException::class);
        $registry->restore($state);
    }

    public static function invalidTables(): array
    {
        return [['duplicate-identity'], ['catalog'], ['ownership'], ['actor'], ['slot']];
    }
}
