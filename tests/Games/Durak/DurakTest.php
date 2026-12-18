<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Games\Durak;

use DomainException;
use InvalidArgumentException;
use P5ych0\CardGames\Game\GameCommand;
use P5ych0\CardGames\Tests\Support\DealScenario;
use P5ych0\CardGames\Game\GameRegistry;
use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Game\Session;
use P5ych0\CardGames\Game\Viewer;
use P5ych0\CardGames\Games\Common\Cards;
use P5ych0\CardGames\Games\Durak\DurakModule;
use P5ych0\CardGames\Runtime\RandomStream;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DurakTest extends TestCase
{
    public static function tables(): array
    {
        return [[false, 2, '36', 'all', 'loser'], [true, 3, '36', 'all', 'clockwise'], [true, 6, '36', 'neighbours', 'loser'], [false, 4, '52', 'all', 'clockwise']];
    }

    #[DataProvider('tables')]
    public function testCompleteMatchesSurviveEveryCheckpoint(bool $transfer, int $players, string $pack, string $throwers, string $dealerOrder): void
    {
        $registry = $this->registry($transfer);
        $game = $registry->start($transfer ? 'durak-transfer' : 'durak', GameSetup::numbered(
            $players,
            ['hands' => 2, 'pack' => $pack, 'throwers' => $throwers, 'first-bout-limit' => 5, 'dealer-order' => $dealerOrder]
        ));
        DealScenario::finish($game);
        $physical = $game->snapshot()['state']['table']['deck']['physical_ids'];
        for ($step = 0; $step < 3000 && !$game->view(new Viewer())->status->isTerminal(); ++$step) {
            $game = DealScenario::finish($registry->restore($game->snapshot()));
            $this->play($game);
        }
        self::assertTrue($game->view(new Viewer())->status->isTerminal(), 'A legal defensive policy must finish these deterministic fixtures.');
        self::assertCount(2, $game->snapshot()['state']['state']['history']);
        $loser = $game->snapshot()['state']['state']['history'][0];
        $expected = $dealerOrder === 'loser' && $loser !== '' ? $loser : 'p1';
        self::assertSame($expected, $game->snapshot()['state']['dealer']['rounds'][1]['seat']);
        self::assertSame($physical, $game->snapshot()['state']['table']['deck']['physical_ids']);
        self::assertSame([], $game->view(new Viewer())->actions);
        self::assertNotNull($game->view(new Viewer())->result);
    }

    public function testOwnHandOnlyAndIllegalAttackRollsBack(): void
    {
        $game = $this->registry()->start('durak');
        DealScenario::finish($game);
        $snapshot = $game->snapshot();
        $actor = $snapshot['state']['state']['actor'];
        self::assertStringNotContainsString('Your hand:', implode(' ', $game->view(new Viewer())->lines));
        self::assertStringContainsString('Your hand:', implode(' ', $game->view(new Viewer($actor))->lines));
        $cards = $snapshot['state']['table']['zones']['hand-' . $actor];
        $catalog = $snapshot['state']['table']['deck']['cards'];
        foreach ($cards as $other) {
            if (Cards::rank($catalog[$other]['code']) !== Cards::rank($catalog[$cards[0]]['code'])) {
                try {
                    $game->act(new GameCommand($actor, 'attack', $game->revision(), ['cards' => ['c' . $cards[0], 'c' . $other]]));
                    self::fail('Mixed ranks must be rejected.');
                } catch (DomainException) {
                    self::assertSame($snapshot, $game->snapshot());
                }

                return;
            }
        }
        self::fail('The deterministic fixture needs two different ranks.');
    }

    public function testTakingKeepsTheThrowInWindowOpen(): void
    {
        $game = $this->registry()->start('durak');
        DealScenario::finish($game);
        $s = $game->snapshot()['state']['state'];
        $choice = array_key_first($game->view(new Viewer($s['actor']))->actions['attack']->input->fields['cards']->choices);
        $game->act(new GameCommand($s['actor'], 'attack', $game->revision(), ['cards' => [$choice]]));
        $game->act(new GameCommand($s['defender'], 'take', $game->revision()));
        $state = $game->snapshot()['state']['state'];
        self::assertSame('throw', $state['phase']);
        self::assertTrue($state['taking']);
        self::assertSame($s['attacker'], $state['actor']);
    }

    public function testForgedPartitionIsRejected(): void
    {
        $registry = $this->registry();
        $game = $registry->start('durak');
        $snapshot = DealScenario::finish($game)->snapshot();
        $snapshot['state']['table']['zones']['hand-p2'][] = $snapshot['state']['table']['zones']['hand-p1'][0];
        $this->expectException(InvalidArgumentException::class);
        $registry->restore($snapshot);
    }

    public static function invalidPriorLosers(): array
    {
        return [[[]], ['outsider'], [7]];
    }

    #[DataProvider('invalidPriorLosers')]
    public function testForgedHistoryFailsBeforeDealerSelection(mixed $loser): void
    {
        $registry = $this->registry();
        $snapshot = $registry->start('durak', GameSetup::numbered(2, ['hands' => 2]))->snapshot();
        $snapshot['state']['state']['hand'] = 2;
        $snapshot['state']['state']['history'] = [$loser];
        $this->expectException(InvalidArgumentException::class);
        $registry->restore($snapshot);
    }

    private function registry(bool $transfer = false): GameRegistry
    {
        return new GameRegistry([new DurakModule($transfer)], randomFactory: static fn (): RandomStream => RandomStream::seeded('durak-complete'));
    }

    private function play(Session $game): void
    {
        DealScenario::finish($game);
        $checkpoint = $game->snapshot();
        $s = $checkpoint['state']['state'];
        $actor = $s['actor'];
        $actions = $game->view(new Viewer($actor))->actions;
        $args = [];
        if (isset($actions['next'])) {
            $action = 'next';
        } elseif (isset($actions['pass'])) {
            $action = 'pass';
        } elseif (isset($actions['attack'])) {
            $action = 'attack';
            $args = ['cards' => [array_key_first($actions['attack']->input->fields['cards']->choices)]];
        } else {
            $action = 'take';
            $catalog = $checkpoint['state']['table']['deck']['cards'];
            if (isset($actions['defend'])) {
                foreach ($actions['defend']->input->fields['attack']->choices as $attack => $label) {
                    foreach ($actions['defend']->input->fields['card']->choices as $card => $name) {
                        if (Cards::beats($catalog[(int) substr($card, 1)]['code'], $catalog[(int) substr($attack, 1)]['code'], $s['trump'])) {
                            $action = 'defend';
                            $args = ['attack' => $attack, 'card' => $card];
                            break 2;
                        }
                    }
                }
            }
        }
        $game->act(new GameCommand($actor, $action, $checkpoint['revision'], $args));
    }
}
