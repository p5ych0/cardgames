<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Games;

use DomainException;
use InvalidArgumentException;
use P5ych0\CardGames\Console\ConsoleApplication;
use P5ych0\CardGames\Game\GameCommand;
use P5ych0\CardGames\Game\GameRegistry;
use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Game\GameStatus;
use P5ych0\CardGames\Game\ScoreValue;
use P5ych0\CardGames\Game\Session;
use P5ych0\CardGames\Game\Viewer;
use P5ych0\CardGames\Storage\JsonSessionStore;
use P5ych0\CardGames\Tests\Fixtures\ScoringModule;
use P5ych0\CardGames\Tests\Support\ConsoleHarness;
use P5ych0\CardGames\Tests\Support\FilesystemTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class ScoringConformanceTest extends FilesystemTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->registry = new GameRegistry([new ScoringModule()]);
        $this->store = new JsonSessionStore($this->directory, $this->registry);
    }

    public function testCustomRulesOwnTurnRoundCumulativeAndFinalScoringThroughTheHost(): void
    {
        $this->assertFirstRound();
        $this->act('p1', 'next');
        $session = $this->act('p1', 'claim', ['gain' => 1, 'penalty' => 2]);
        self::assertSame(['Provisional' => [-1, 2]], $this->components($session, 'p1', 'turn'));
        self::assertSame(['Banked' => [18, 2]], $this->components($session, 'p1', 'match'));
        $this->act('p2', 'claim', ['gain' => 4]);
        $session = $this->act('p1', 'settle');
        self::assertSame('final-review', $session->view(new Viewer())->phase);
        self::assertNull($session->view(new Viewer())->result);
        self::assertSame(['Banked' => [17, 2]], $this->components($session, 'p1', 'match'));
        self::assertSame(['Banked' => [21, 2]], $this->components($session, 'p2', 'match'));

        $session = $this->act('p1', 'finalize');
        self::assertSame(['Banked' => [17, 2], 'FinalBonus' => [0, 2], 'Total' => [17, 2]], $this->components($session, 'p1', 'match'));
        self::assertSame(['Banked' => [21, 2], 'FinalBonus' => [5, 2], 'Total' => [26, 2]], $this->components($session, 'p2', 'match'));
        self::assertSame(['p1'], $session->view(new Viewer())->result->winners);
        self::assertSame(['p2'], $session->view(new Viewer())->result->losers);
        self::assertSame(GameStatus::Finished, $session->view(new Viewer())->status);
        $cli = new ConsoleHarness(new ConsoleApplication($this->registry, $this->store));
        self::assertSame(0, $cli->run(['show', 'scores']));
        self::assertStringContainsString('Player 1 [round-2]: Base=-1/2, Bonus=0/2, Total=-1/2', $cli->output);
        self::assertStringContainsString('Player 2 [match]: Banked=21/2, FinalBonus=5/2, Total=26/2', $cli->output);
        self::assertStringContainsString('Winners: p1', $cli->output);
    }

    private function assertFirstRound(): void
    {
        $this->store->create('scores', $this->registry->start('scoring'));
        $session = $this->act('p2', 'claim', ['gain' => 2]);
        self::assertSame(['Provisional' => [6, 2]], $this->components($session, 'p2', 'turn'));
        self::assertSame(['Banked' => [0, 2]], $this->components($session, 'p2', 'match'));
        $session = $this->act('p1', 'claim', ['gain' => 5]);
        self::assertSame('round-review', $session->view(new Viewer())->phase);
        self::assertSame(['Provisional' => [15, 2]], $this->components($session, 'p1', 'turn'));
        self::assertNull($session->view(new Viewer())->result);

        $session = $this->act('p1', 'settle');
        self::assertSame(['Base' => [15, 2], 'Bonus' => [3, 2], 'Total' => [18, 2]], $this->components($session, 'p1', 'round-1'));
        self::assertSame(['Banked' => [18, 2]], $this->components($session, 'p1', 'match'));
        self::assertSame(GameStatus::Waiting, $session->view(new Viewer())->status);
        $before = file_get_contents($this->directory . '/scores.json');
        try {
            $this->act('p1', 'settle');
            self::fail('A settled round was counted twice.');
        } catch (DomainException) {
            self::assertSame($before, file_get_contents($this->directory . '/scores.json'));
        }
        $this->store = new JsonSessionStore($this->directory, new GameRegistry([new ScoringModule()]));
        self::assertSame($session->snapshot(), $this->store->load('scores')->snapshot());
    }

    public function testCheckpointAtEveryDecisionBoundaryDoesNotReapplyAwards(): void
    {
        $session = $this->registry->start('scoring');
        $resumed = $this->registry->restore($session->snapshot());
        foreach (self::moves() as [$actor, $action, $input]) {
            $command = new GameCommand($actor, $action, $session->revision(), $input);
            $session->act($command);
            $resumed->act($command);
            self::assertSame($session->snapshot(), $resumed->snapshot());
            $snapshot = $resumed->snapshot();
            $resumed = $this->registry->restore(json_decode(json_encode($snapshot, JSON_THROW_ON_ERROR), true, 64, JSON_THROW_ON_ERROR));
            self::assertEquals($session->view(new Viewer()), $resumed->view(new Viewer()));
            self::assertSame($snapshot, $resumed->snapshot());
        }
    }

    #[DataProvider('factors')]
    public function testCustomConfigurationChangesTheModelsArithmetic(int $factor, int $provisional, int $settled): void
    {
        $session = $this->registry->start('scoring', GameSetup::numbered(2, ['rounds' => 1, 'factor' => $factor]));
        $session->act(new GameCommand('p2', 'claim', 0, ['gain' => 5, 'penalty' => 1]));
        self::assertSame(['Provisional' => [$provisional, 2]], $this->components($session, 'p2', 'turn'));
        $session->act(new GameCommand('p1', 'claim', 1, ['gain' => 0]));
        $session->act(new GameCommand('p1', 'settle', 2));
        self::assertSame(['Banked' => [$settled, 2]], $this->components($session, 'p2', 'match'));
    }

    public static function factors(): array
    {
        return [[1, 3, 6], [4, 18, 21]];
    }

    #[DataProvider('ties')]
    public function testTheModelChoosesItsTieBreakOrSharedVictory(array $gains, array $winners, array $ranking): void
    {
        $session = $this->registry->start('scoring');
        foreach (self::moves() as [$actor, $action, $input]) {
            if ($action === 'claim') {
                $input = ['gain' => array_shift($gains)];
            }
            $session->act(new GameCommand($actor, $action, $session->revision(), $input));
        }
        self::assertSame($winners, $session->view(new Viewer())->result->winners);
        self::assertSame($ranking, $session->view(new Viewer())->result->ranking);
    }

    public static function ties(): array
    {
        return [[[0, 0, 0, 0], ['p1', 'p2'], [['p1', 'p2']]], [[1, 0, 1, 0], ['p2'], [['p2'], ['p1']]]];
    }

    #[DataProvider('invalidTransitions')]
    public function testTheHostRespectsModelOwnedTurnOrderAndScoringBoundaries(string $actor, string $action, array $input): void
    {
        $session = $this->registry->start('scoring');
        $before = $session->snapshot();
        try {
            $session->act(new GameCommand($actor, $action, 0, $input));
            self::fail('A model rule was bypassed.');
        } catch (DomainException) {
            self::assertSame($before, $session->snapshot());
        }
    }

    public static function invalidTransitions(): array
    {
        return [['p1', 'claim', ['gain' => 2]], ['p1', 'settle', []], ['p1', 'next', []], ['p1', 'finalize', []]];
    }

    #[DataProvider('tamperedScores')]
    public function testModelRejectsTamperedRoundOrFinalScores(string $part): void
    {
        $session = $this->registry->start('scoring');
        foreach (self::moves() as [$actor, $action, $input]) {
            $session->act(new GameCommand($actor, $action, $session->revision(), $input));
        }
        $snapshot = $session->snapshot();
        if ($part === 'round') {
            ++$snapshot['state']['history'][0]['scores']['p1']['Total'];
        } else {
            ++$snapshot['state']['final']['p1']['Total'];
        }
        $this->expectException(InvalidArgumentException::class);
        $this->registry->restore($snapshot);
    }

    public static function tamperedScores(): array
    {
        return [['round'], ['final']];
    }

    private function act(string $actor, string $action, array $input = []): Session
    {
        return $this->store->update('scores', static function (Session $session) use ($actor, $action, $input): void {
            $session->act(new GameCommand($actor, $action, $session->revision(), $input));
        });
    }

    private function components(Session $session, string $actor, string $scope): array
    {
        foreach ($session->view(new Viewer())->scores as $score) {
            if ($score->subject === $actor && $score->scope === $scope) {
                return array_map(static fn (ScoreValue $value): array => [$value->numerator, $value->denominator], $score->components);
            }
        }
        self::fail('Expected score scope is absent.');
    }

    private static function moves(): array
    {
        return [['p2', 'claim', ['gain' => 2]], ['p1', 'claim', ['gain' => 5]], ['p1', 'settle', []], ['p1', 'next', []],
            ['p1', 'claim', ['gain' => 1, 'penalty' => 2]], ['p2', 'claim', ['gain' => 4]], ['p1', 'settle', []], ['p1', 'finalize', []]];
    }
}
