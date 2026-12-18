<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Games\Preferans;

use P5ych0\CardGames\Game\GameCommand;
use P5ych0\CardGames\Game\GameRegistry;
use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Game\Session;
use P5ych0\CardGames\Game\Viewer;
use P5ych0\CardGames\Games\Preferans\PreferansModule;
use P5ych0\CardGames\Runtime\RandomStream;
use PHPUnit\Framework\TestCase;

final class PreferansDefenceTest extends TestCase
{
    public function testReturnedWhistControlsBothOpenHandsAndExcludesHalfWhisterConsolation(): void
    {
        $game = $this->declared('6S', ['gentleman' => true]);
        $this->act($game, 'p2', 'pass');
        $this->act($game, 'p3', 'half');
        $this->act($game, 'p2', 'whist');
        $this->act($game, 'p2', 'open');
        $controlled = false;
        for ($step = 0; $step < 30; ++$step) {
            $s = $game->snapshot()['state']['state'];
            if ($s['turn'] === 'p3') {
                self::assertSame('p2', $s['actor']);
                self::assertSame([], $game->view(new Viewer('p3'))->actions);
                $controlled = true;
            }
            $card = array_key_first($game->view(new Viewer($s['actor']))->actions['play']->input->fields['card']->choices);
            $this->act($game, $s['actor'], 'play', ['card' => $card]);
        }
        self::assertTrue($controlled);
        self::assertTrue($game->view(new Viewer())->status->isTerminal());
        $record = $game->snapshot()['state']['state']['history'][0];
        self::assertSame('p3', $record['excluded']);
        self::assertSame(['p2'], $record['whisters']);
        self::assertSame(0, $game->snapshot()['state']['state']['ledger']['whists']['p3']['p1']);
    }

    public function testGentlemanOptionAllowsFirstWhisterToOfferHalfAfterAPass(): void
    {
        foreach ([false, true] as $gentleman) {
            $game = $this->declared('6S', ['gentleman' => $gentleman]);
            $this->act($game, 'p2', 'whist');
            $this->act($game, 'p3', 'pass');
            self::assertSame($gentleman, isset($game->view(new Viewer('p2'))->actions['half']));
            if ($gentleman) {
                $this->act($game, 'p2', 'half');
                $this->act($game, 'p3', 'accept-half');
                self::assertTrue($game->view(new Viewer())->status->isTerminal());
                self::assertSame(4, $game->snapshot()['state']['state']['ledger']['whists']['p2']['p1']);
            }
        }
    }

    public function testMisereDeclarerLeadsBeforeDefendersOpen(): void
    {
        $game = $this->declared('misere');
        $snapshot = $game->snapshot();
        $cardId = $snapshot['state']['table']['zones']['hand-p2'][0];
        $code = $snapshot['state']['table']['deck']['cards'][$cardId]['code'];
        self::assertFalse($snapshot['state']['state']['open']);
        self::assertStringNotContainsString($code, implode(' ', $game->view(new Viewer())->lines));
        $card = array_key_first($game->view(new Viewer('p1'))->actions['play']->input->fields['card']->choices);
        $this->act($game, 'p1', 'play', ['card' => $card]);
        self::assertTrue($game->snapshot()['state']['state']['open']);
        self::assertStringContainsString($code, implode(' ', $game->view(new Viewer())->lines));
    }

    private function declared(string $contract, array $options = []): Session
    {
        $registry = new GameRegistry([new PreferansModule()], randomFactory: static fn (): RandomStream => RandomStream::seeded('preferans-defence'));
        $game = $registry->start('preferans-sochi', GameSetup::numbered(3, [...$options, 'hands' => 1]));
        $this->deal($game);
        $this->act($game, 'p1', 'bid', ['contract' => $contract]);
        $this->act($game, 'p2', 'pass');
        $this->act($game, 'p3', 'pass');
        $discard = array_slice(array_keys($game->view(new Viewer('p1'))->actions['declare']->input->fields['discard']->choices), 0, 2);
        $this->act($game, 'p1', 'declare', ['contract' => $contract, 'discard' => $discard]);

        return $game;
    }

    public function testSevenExitAppliesOnlyAfterRaspasyAndResetsAfterAContract(): void
    {
        $registry = new GameRegistry([new PreferansModule()], randomFactory: static fn (): RandomStream => RandomStream::seeded('seven-exit'));
        $game = $registry->start('preferans-sochi', GameSetup::numbered(3, ['hands' => 3, 'exit-seven' => true]));
        $this->deal($game);
        foreach (['p1', 'p2', 'p3'] as $id) {
            $this->act($game, $id, 'pass');
        }
        for ($step = 0; $step < 30; ++$step) {
            $actor = $game->snapshot()['state']['state']['actor'];
            $card = array_key_first($game->view(new Viewer($actor))->actions['play']->input->fields['card']->choices);
            $this->act($game, $actor, 'play', ['card' => $card]);
        }
        $this->act($game, 'p1', 'next');
        $this->deal($game);
        $choices = $game->view(new Viewer('p2'))->actions['bid']->input->fields['contract']->choices;
        self::assertArrayNotHasKey('6S', $choices);
        self::assertArrayHasKey('7S', $choices);
        $this->act($game, 'p2', 'bid', ['contract' => '7S']);
        $this->act($game, 'p3', 'pass');
        $this->act($game, 'p1', 'pass');
        $discard = array_slice(array_keys($game->view(new Viewer('p2'))->actions['declare']->input->fields['discard']->choices), 0, 2);
        $this->act($game, 'p2', 'declare', ['contract' => '7S', 'discard' => $discard]);
        $this->act($game, 'p3', 'pass');
        $this->act($game, 'p1', 'pass');
        $this->act($game, 'p2', 'next');
        $this->deal($game);
        self::assertArrayHasKey('6S', $game->view(new Viewer('p3'))->actions['bid']->input->fields['contract']->choices);
    }

    private function deal(Session $game): void
    {
        $this->act($game, $game->snapshot()['state']['state']['actor'], 'cut', ['count' => 4]);
        $this->act($game, $game->snapshot()['state']['state']['dealer'], 'deal');
    }

    private function act(Session $game, string $actor, string $action, array $arguments = []): void
    {
        $game->act(new GameCommand($actor, $action, $game->snapshot()['revision'], $arguments));
    }
}
