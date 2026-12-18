<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Games\Durak;

use DomainException;
use P5ych0\CardGames\Game\GameCommand;
use P5ych0\CardGames\Tests\Support\DealScenario;
use P5ych0\CardGames\Game\GameRegistry;
use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Game\Session;
use P5ych0\CardGames\Game\Viewer;
use P5ych0\CardGames\Games\Durak\DurakModule;
use P5ych0\CardGames\Runtime\RandomStream;
use PHPUnit\Framework\TestCase;

final class DurakTransferTest extends TestCase
{
    public function testChainedTransfersAndTheFailedDefenderSkip(): void
    {
        $game = $this->rig([['S6', 'S7', 'S8', 'S9', 'S+'], ['H6', 'H7'], ['D6', 'D7', 'D8']]);
        $this->cardAction($game, 'p1', 'attack', 'S6');
        $this->cardAction($game, 'p2', 'transfer', 'H6');
        $this->cardAction($game, 'p3', 'transfer', 'D6');
        $s = $game->snapshot()['state']['state'];
        self::assertSame('p1', $s['defender']);
        self::assertSame('p1', $s['original']);
        self::assertSame('p3', $s['attacker']);
        self::assertSame(4, $s['limit']);
        $game->act(new GameCommand('p1', 'take', $game->revision()));
        while ($game->snapshot()['state']['state']['phase'] === 'throw') {
            $snapshot = $game->snapshot();
            $game->act(new GameCommand($snapshot['state']['state']['actor'], 'pass', $snapshot['revision']));
        }
        self::assertCount(7, $game->snapshot()['state']['table']['zones']['hand-p1']);
        self::assertSame('p2', $game->snapshot()['state']['state']['attacker']);
    }

    public function testTransferCannotOverloadTheNextDefender(): void
    {
        $game = $this->rig([['S6', 'S7'], ['H6', 'H7'], ['D7']]);
        $this->cardAction($game, 'p1', 'attack', 'S6');
        self::assertArrayNotHasKey('transfer', $game->view(new Viewer('p2'))->actions);
        $before = $game->snapshot();
        try {
            $this->cardAction($game, 'p2', 'transfer', 'H6');
            self::fail('The next defender has only one card for two attacks.');
        } catch (DomainException) {
            self::assertSame($before, $game->snapshot());
        }
    }

    public function testFirstBoutTransferCanBeDisabled(): void
    {
        $registry = new GameRegistry([new DurakModule(true)], randomFactory: static fn (): RandomStream => RandomStream::seeded('first-bout'));
        $game = $registry->start('durak-transfer', GameSetup::numbered(2, ['transfer-first' => false]));
        DealScenario::finish($game);
        $s = $game->snapshot()['state']['state'];
        $card = array_key_first($game->view(new Viewer($s['actor']))->actions['attack']->input->fields['cards']->choices);
        $game->act(new GameCommand($s['actor'], 'attack', $game->revision(), ['cards' => [$card]]));
        self::assertArrayNotHasKey('transfer', $game->view(new Viewer($s['defender']))->actions);
    }

    public function testAttackerRefillsFirstAndFaceUpTrumpRemainsAtBottom(): void
    {
        $registry = new GameRegistry([new DurakModule()], randomFactory: static fn (): RandomStream => RandomStream::seeded('refill'));
        $game = $registry->start('durak');
        DealScenario::finish($game);
        $before = $game->snapshot();
        $s = $before['state']['state'];
        $stock = $before['state']['table']['deck']['stock'];
        self::assertSame($s['trump_card'], $before['state']['table']['deck']['cards'][$stock[0]]['code']);
        $choice = array_key_first($game->view(new Viewer($s['actor']))->actions['attack']->input->fields['cards']->choices);
        $game->act(new GameCommand($s['actor'], 'attack', $game->revision(), ['cards' => [$choice]]));
        $game->act(new GameCommand($s['defender'], 'take', $game->revision()));
        $game->act(new GameCommand($s['attacker'], 'pass', $game->revision()));
        self::assertContains($stock[array_key_last($stock)], $game->snapshot()['state']['table']['zones']['hand-' . $s['attacker']]);
        self::assertCount(6, $game->snapshot()['state']['table']['zones']['hand-' . $s['attacker']]);
    }

    private function cardAction(Session $game, string $actor, string $action, string $code): void
    {
        $snapshot = $game->snapshot();
        foreach ($snapshot['state']['table']['zones']['hand-' . $actor] as $id) {
            if ($snapshot['state']['table']['deck']['cards'][$id]['code'] === $code) {
                $game->act(new GameCommand($actor, $action, $snapshot['revision'], ['cards' => ['c' . $id]]));

                return;
            }
        }
        self::fail('Fixture card not found.');
    }

    private function rig(array $hands): Session
    {
        $registry = new GameRegistry([new DurakModule(true)]);
        $game = $registry->start('durak-transfer', GameSetup::numbered(count($hands)));
        $snapshot = DealScenario::finish($game)->snapshot();
        $table = &$snapshot['state']['table'];
        $byCode = array_flip(array_column($table['deck']['cards'], 'code'));
        $inPlay = [];
        foreach ($hands as $seat => $cards) {
            $ids = array_map(static fn (string $code): int => $byCode[$code], $cards);
            $table['zones']['hand-p' . ($seat + 1)] = $ids;
            $inPlay = [...$inPlay, ...$ids];
        }
        $table['deck']['stock'] = [];
        $table['deck']['in_play'] = $inPlay;
        $table['deck']['discarded'] = array_values(array_diff(array_keys($table['deck']['cards']), $inPlay));
        $s = &$snapshot['state']['state'];
        $s['actor'] = $s['attacker'] = $s['original'] = 'p1';
        $s['defender'] = 'p2';
        $s['trump'] = 'C';
        $s['trump_card'] = 'CA';
        $s['limit'] = count($hands[1]);
        $s['bout'] = 5;

        return $registry->restore($snapshot);
    }
}
