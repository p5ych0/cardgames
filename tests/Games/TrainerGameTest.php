<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Games;

use DomainException;
use InvalidArgumentException;
use P5ych0\CardDeck\Cards\StandardDeck;
use P5ych0\CardDeck\Game\Deal;
use P5ych0\CardDeck\Shufflers\UniformShuffle;
use P5ych0\CardGames\Console\TextRenderer;
use P5ych0\CardGames\Examples\Trainer\TrainerGame;
use P5ych0\CardGames\Examples\Trainer\TrainerModule;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Random\Engine\Xoshiro256StarStar;
use Random\Randomizer;

final class TrainerGameTest extends TestCase
{
    private function game(int $seat = 1): TrainerGame
    {
        return TrainerGame::start($seat, new UniformShuffle(new Randomizer(new Xoshiro256StarStar(42))));
    }

    public function testRoundAndResumePreserveTheExactRemainingDeal(): void
    {
        $game = $this->game();
        self::assertFalse($game->view()->complete);
        self::assertContains('Your hand: (empty)', $game->view()->lines);
        $game->act('deal');
        $snapshot = $game->snapshot();
        self::assertSame([2, 2, 2], array_map('count', $snapshot['deal']['hands']));
        $restored = TrainerGame::restore(json_decode(json_encode($snapshot, JSON_THROW_ON_ERROR), true, 64, JSON_THROW_ON_ERROR));
        self::assertSame($snapshot, $restored->snapshot());
        $game->act('finish');
        for ($round = 0; $round < 4; ++$round) {
            $restored->act('deal');
        }
        self::assertSame($game->snapshot(), $restored->snapshot());
        self::assertTrue($restored->view()->complete);
        self::assertSame([], $restored->view()->actions);
        self::assertSame([10, 10, 10], array_map('count', $restored->snapshot()['deal']['hands']));
        self::assertCount(2, $restored->snapshot()['deal']['talon']);
        self::assertSame([], $restored->snapshot()['deal']['deck']['stock']);
    }

    public function testOnlySelectedPlayersCardsAreRendered(): void
    {
        $game = $this->game();
        $game->act('finish');
        $state = $game->snapshot()['deal'];
        $view = $game->view();
        $codes = array_map(static fn (int $id): string => $state['deck']['cards'][$id]['code'], $state['hands'][1]);
        self::assertContains('Your hand: ' . implode(' ', $codes), $view->lines);
        self::assertContains('Seat: 2 of 3', $view->lines);
        $output = (new TextRenderer())->render($view);
        foreach ([...$state['hands'][0], ...$state['hands'][2], ...$state['talon']] as $id) {
            self::assertStringNotContainsString($state['deck']['cards'][$id]['code'], $output);
        }
        foreach ($state['deck']['physical_ids'] as $id) {
            self::assertStringNotContainsString($id, $output);
        }
        self::assertStringNotContainsString('physical_ids', $output);
    }

    #[DataProvider('invalidActions')]
    public function testInvalidActionsDoNotMutateState(string $action, array $arguments): void
    {
        $game = $this->game();
        $snapshot = $game->snapshot();
        try {
            $game->act($action, $arguments);
            self::fail('Invalid action accepted.');
        } catch (InvalidArgumentException) {
            self::assertSame($snapshot, $game->snapshot());
        }
    }

    public static function invalidActions(): array
    {
        return [['unknown', []], ['deal', ['seat' => '2']], ['finish', ['rounds' => '2']]];
    }

    public function testCompletedTrainerRejectsFurtherActions(): void
    {
        $game = $this->game();
        $game->act('finish');
        $this->expectException(DomainException::class);
        $game->act('deal');
    }

    #[DataProvider('invalidOptions')]
    public function testModuleValidatesOptions(array $options): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new TrainerModule())->start($options);
    }

    public static function invalidOptions(): array
    {
        return [[['seat' => '0']], [['seat' => '4']], [['seat' => '01']], [['seat' => 1]], [['seed' => '42']]];
    }

    #[DataProvider('invalidSeats')]
    public function testCoreValidatesSeats(int $seat): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->game($seat);
    }

    public static function invalidSeats(): array
    {
        return [[-1], [3]];
    }

    #[DataProvider('invalidEnvelopes')]
    public function testRestoreRejectsInvalidEnvelope(array $changes): void
    {
        $snapshot = array_replace($this->game()->snapshot(), $changes);
        $this->expectException(InvalidArgumentException::class);
        TrainerGame::restore($snapshot);
    }

    public static function invalidEnvelopes(): array
    {
        return [[['version' => 2]], [['selected_seat' => '1']], [['selected_seat' => 3]],
            [['deal' => null]], [['unexpected' => true]]];
    }

    #[DataProvider('incompatibleDeals')]
    public function testRestoreRejectsOtherValidDealProtocols(int $players, int $talon, int $round, int $cards): void
    {
        $deck = $cards === 32 ? StandardDeck::cards32() : StandardDeck::cards36();
        $deal = Deal::start($deck, $players);
        $deal->reserve($talon);
        if ($round > 0) {
            $deal->dealRound($round);
        }
        $this->expectException(InvalidArgumentException::class);
        TrainerGame::restore(['version' => 1, 'selected_seat' => 0, 'deal' => $deal->snapshot()]);
    }

    public static function incompatibleDeals(): array
    {
        return [[2, 2, 0, 32], [3, 1, 0, 32], [3, 2, 1, 32], [3, 2, 0, 36]];
    }

    public function testRestoreRejectsDiscardsAndUnevenHands(): void
    {
        $deal = Deal::start(StandardDeck::cards32(), 3);
        $deal->reserve(2);
        $deal->dealRound(2);
        $deal->discard(0, $deal->hand(0)[0]);
        $this->expectException(InvalidArgumentException::class);
        TrainerGame::restore(['version' => 1, 'selected_seat' => 0, 'deal' => $deal->snapshot()]);
    }
}
