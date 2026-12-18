<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Games;

use DomainException;
use InvalidArgumentException;
use P5ych0\CardDeck\Cards\StandardDeck;
use P5ych0\CardDeck\Game\Deal;
use P5ych0\CardGames\Console\TextRenderer;
use P5ych0\CardGames\Examples\Trainer\TrainerModule;
use P5ych0\CardGames\Game\GameCommand;
use P5ych0\CardGames\Game\GameRegistry;
use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Game\GameStatus;
use P5ych0\CardGames\Game\Viewer;
use P5ych0\CardGames\Runtime\RandomStream;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TrainerGameTest extends TestCase
{
    private function registry(): GameRegistry
    {
        return new GameRegistry([new TrainerModule()], randomFactory: static fn (): RandomStream => RandomStream::seeded('trainer'));
    }

    public function testRoundAndResumePreserveTheExactRemainingDealAndLaterShuffle(): void
    {
        $registry = $this->registry();
        $game = $registry->start('trainer', GameSetup::numbered(3, ['hands' => 2]));
        self::assertSame(GameStatus::Active, $game->view(new Viewer('p1'))->status);
        self::assertContains('Your hand: (empty)', $game->view(new Viewer('p1'))->lines);
        $game->act(new GameCommand('p2', 'deal', 0));
        $snapshot = $game->snapshot();
        self::assertSame([2, 2, 2], array_map('count', $snapshot['state']['deal']['hands']));
        $restored = $registry->restore(json_decode(json_encode($snapshot, JSON_THROW_ON_ERROR), true, 64, JSON_THROW_ON_ERROR));
        self::assertSame($snapshot, $restored->snapshot());
        foreach (['finish', 'pause', 'resume', 'next', 'finish'] as $action) {
            $game->act(new GameCommand('p1', $action, $game->revision()));
            $restored->act(new GameCommand('p3', $action, $restored->revision()));
            self::assertSame($game->snapshot(), $restored->snapshot());
        }
        self::assertSame(GameStatus::Finished, $restored->view(new Viewer('p1'))->status);
        self::assertSame([], $restored->view(new Viewer('p1'))->actions);
        self::assertSame([10, 10, 10], array_map('count', $restored->snapshot()['state']['deal']['hands']));
        self::assertCount(2, $restored->snapshot()['state']['deal']['talon']);
        self::assertSame([], $restored->snapshot()['state']['deal']['deck']['stock']);
        self::assertSame($snapshot['state']['deal']['deck']['physical_ids'], $restored->snapshot()['state']['deal']['deck']['physical_ids']);
        self::assertGreaterThan($snapshot['random']['counter'], $restored->snapshot()['random']['counter']);
    }

    public function testOnlySelectedPlayersCardsAreRenderedAndSpectatorsSeeNoCards(): void
    {
        $game = $this->registry()->start('trainer');
        $game->act(new GameCommand('p1', 'finish', 0));
        $state = $game->snapshot()['state']['deal'];
        $view = $game->view(new Viewer('p2'));
        $codes = array_map(static fn (int $id): string => $state['deck']['cards'][$id]['code'], $state['hands'][1]);
        self::assertContains('Your hand: ' . implode(' ', $codes), $view->lines);
        self::assertContains('Seat: 2 of 3 (p2)', $view->lines);
        $renderer = new TextRenderer();
        $output = $renderer->render($view, $game->revision());
        foreach ([...$state['hands'][0], ...$state['hands'][2], ...$state['talon']] as $id) {
            self::assertStringNotContainsString($state['deck']['cards'][$id]['code'], $output);
        }
        $public = $renderer->render($game->view(new Viewer()), $game->revision());
        foreach ($state['deck']['cards'] as $card) {
            self::assertStringNotContainsString($card['code'], $public);
        }
        foreach ($state['deck']['physical_ids'] as $id) {
            self::assertStringNotContainsString($id, $output . $public);
        }
        self::assertStringNotContainsString($game->snapshot()['random']['key'], $output . $public);
        self::assertSame([], $game->view(new Viewer())->actions);
    }

    public function testPauseBlocksDealingResumeRestoresFlowAndAbortIsDistinctFromCompletion(): void
    {
        $game = $this->registry()->start('trainer');
        $game->act(new GameCommand('p1', 'pause', 0));
        self::assertSame(GameStatus::Paused, $game->view(new Viewer('p2'))->status);
        self::assertSame(['resume', 'abort'], array_keys($game->view(new Viewer('p2'))->actions));
        try {
            $game->act(new GameCommand('p2', 'deal', 1));
            self::fail('Paused game advanced.');
        } catch (DomainException) {
            self::assertSame(1, $game->revision());
        }
        $game->act(new GameCommand('p3', 'resume', 1));
        $game->act(new GameCommand('p2', 'abort', 2));
        self::assertSame(GameStatus::Aborted, $game->view(new Viewer('p1'))->status);
        self::assertSame('aborted', $game->view(new Viewer())->result->outcome);
        self::assertSame([], $game->view(new Viewer())->result->winners);
    }

    public function testHandBoundaryDoesNotFinishAMultiHandSession(): void
    {
        $game = $this->registry()->start('trainer', GameSetup::numbered(3, ['hands' => 2]));
        for ($round = 0; $round < 5; ++$round) {
            $game->act(new GameCommand('p1', 'deal', $round));
        }
        self::assertSame(GameStatus::Waiting, $game->view(new Viewer('p1'))->status);
        self::assertSame('hand-complete', $game->view(new Viewer('p1'))->phase);
        self::assertNull($game->view(new Viewer())->result);
        self::assertArrayHasKey('next', $game->view(new Viewer('p1'))->actions);
    }

    #[DataProvider('invalidActions')]
    public function testInvalidActionsDoNotMutateState(string $action, array $arguments): void
    {
        $game = $this->registry()->start('trainer');
        $snapshot = $game->snapshot();
        try {
            $game->act(new GameCommand('p1', $action, 0, $arguments));
            self::fail('Invalid action accepted.');
        } catch (InvalidArgumentException | DomainException) {
            self::assertSame($snapshot, $game->snapshot());
        }
    }

    public static function invalidActions(): array
    {
        return [['unknown', []], ['deal', ['seat' => '2']], ['finish', ['rounds' => '2']], ['next', []], ['resume', []]];
    }

    public function testCompletedTrainerRejectsFurtherActions(): void
    {
        $game = $this->registry()->start('trainer');
        $game->act(new GameCommand('p1', 'finish', 0));
        $this->expectException(DomainException::class);
        $game->act(new GameCommand('p1', 'deal', 1));
    }

    #[DataProvider('invalidStates')]
    public function testRestoreRejectsInvalidState(array $changes): void
    {
        $registry = $this->registry();
        $snapshot = $registry->start('trainer')->snapshot();
        $snapshot['state'] = array_replace($snapshot['state'], $changes);
        $this->expectException(InvalidArgumentException::class);
        $registry->restore($snapshot);
    }

    public static function invalidStates(): array
    {
        return [[['hand_number' => 0]], [['hand_number' => 2]], [['hand_number' => '1']], [['paused' => 1]],
            [['aborted' => 1]], [['paused' => true, 'aborted' => true]], [['deal' => null]], [['unexpected' => true]]];
    }

    public function testLegacyDeckStateCannotAllocateNewIdentitiesDuringRestore(): void
    {
        $registry = $this->registry();
        $snapshot = $registry->start('trainer')->snapshot();
        $snapshot['state']['deal']['deck']['version'] = 1;
        unset($snapshot['state']['deal']['deck']['physical_ids'], $snapshot['state']['deal']['deck']['next_id']);
        $this->expectException(InvalidArgumentException::class);
        $registry->restore($snapshot);
    }

    #[DataProvider('incompatibleDeals')]
    public function testRestoreRejectsOtherValidDealProtocols(int $players, int $talon, int $round, int $cards, bool $discard): void
    {
        $deal = Deal::start($cards === 32 ? StandardDeck::cards32() : StandardDeck::cards36(), $players);
        $deal->reserve($talon);
        if ($round > 0) {
            $deal->dealRound($round);
        }
        if ($discard) {
            $deal->discard(0, $deal->hand(0)[0]);
        }
        $registry = $this->registry();
        $snapshot = $registry->start('trainer')->snapshot();
        $snapshot['state']['deal'] = $deal->snapshot();
        $this->expectException(InvalidArgumentException::class);
        $registry->restore($snapshot);
    }

    public static function incompatibleDeals(): array
    {
        return [[2, 2, 0, 32, false], [3, 1, 0, 32, false], [3, 2, 1, 32, false],
            [3, 2, 0, 36, false], [3, 2, 2, 32, true]];
    }
}
