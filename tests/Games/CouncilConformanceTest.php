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
use P5ych0\CardGames\Game\Player;
use P5ych0\CardGames\Game\Viewer;
use P5ych0\CardGames\Runtime\RandomStream;
use P5ych0\CardGames\Tests\Fixtures\CouncilModule;
use P5ych0\CardGames\Tests\Fixtures\MutableClock;
use PHPUnit\Framework\TestCase;

final class CouncilConformanceTest extends TestCase
{
    private function roster(): GameSetup
    {
        return new GameSetup([new Player('captain', 'Captain', team: 'sun'), new Player('challenger', 'Challenger', team: 'moon'),
            new Player('ally', 'Ally', 'external-bot', 'sun'), new Player('partner', 'Partner', team: 'moon')]);
    }

    public function testModelOwnedTeamsAreValidatedBeforeRandomness(): void
    {
        $calls = 0;
        $registry = new GameRegistry([new CouncilModule()], randomFactory: static function () use (&$calls): RandomStream {
            ++$calls;

            return RandomStream::seeded('council');
        });
        try {
            $registry->start('council', GameSetup::numbered(4));
            self::fail('Invalid teams accepted.');
        } catch (InvalidArgumentException) {
            self::assertSame(0, $calls);
        }
        $registry->start('council', $this->roster());
        self::assertSame(1, $calls);
    }

    public function testAnInterruptBelongsToAnotherActorAndResultsBelongToTeams(): void
    {
        $registry = new GameRegistry([new CouncilModule()], new MutableClock());
        $session = $registry->start('council', $this->roster());
        self::assertSame([], $session->view(new Viewer('ally'))->actions);
        self::assertSame([], $session->view(new Viewer())->actions);
        self::assertSame(['bid'], array_keys($session->view(new Viewer('captain'))->actions));
        try {
            $session->act(new GameCommand('challenger', 'bid', 0, ['amount' => 4]));
            self::fail('Wrong actor bid.');
        } catch (DomainException) {
            self::assertSame(0, $session->revision());
        }
        $session->act(new GameCommand('captain', 'bid', 0, ['amount' => 4]));
        self::assertSame([], $session->view(new Viewer('captain'))->actions);
        self::assertSame(['challenge', 'accept'], array_keys($session->view(new Viewer('challenger'))->actions));
        $restored = $registry->restore($session->snapshot());
        $restored->act(new GameCommand('challenger', 'challenge', 1));
        $view = $restored->view(new Viewer());
        self::assertSame(GameStatus::Finished, $view->status);
        self::assertSame(['moon'], $view->result->winners);
        self::assertSame(['sun'], $view->result->losers);
        self::assertSame(['main-pot' => ['moon'], 'bonus-pot' => ['sun']], $view->result->awards);
        self::assertStringContainsString('Losers: sun', (new TextRenderer())->render($view, 2));
    }

    public function testDeadlineSurvivesRestoreWithoutHostSchedulingOrAutomaticPause(): void
    {
        $clock = new MutableClock();
        $registry = new GameRegistry([new CouncilModule()], $clock);
        $session = $registry->start('council', $this->roster());
        $session->act(new GameCommand('captain', 'bid', 0, ['amount' => 2]));
        $snapshot = $session->snapshot();
        self::assertSame(1030, $snapshot['state']['deadline']);
        $clock->timestamp = 1030;
        $resumed = $registry->restore($snapshot);
        self::assertSame($snapshot, $resumed->snapshot());
        self::assertSame([], $resumed->view(new Viewer('challenger'))->actions);
        self::assertSame(['timeout'], array_keys($resumed->view(new Viewer('captain'))->actions));
        self::assertSame(1, $resumed->revision());
        $resumed->act(new GameCommand('captain', 'timeout', 1));
        self::assertSame(['sun'], $resumed->view(new Viewer())->result->winners);
    }
}
