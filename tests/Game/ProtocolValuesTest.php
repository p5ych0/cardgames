<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Game;

use Closure;
use DomainException;
use InvalidArgumentException;
use P5ych0\CardGames\Console\TextRenderer;
use P5ych0\CardGames\Game\ActionDefinition;
use P5ych0\CardGames\Game\GameCommand;
use P5ych0\CardGames\Game\GameDefinition;
use P5ych0\CardGames\Game\GameResult;
use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Game\GameStatus;
use P5ych0\CardGames\Game\GameView;
use P5ych0\CardGames\Game\ModelIdentity;
use P5ych0\CardGames\Game\Player;
use P5ych0\CardGames\Game\PlayerLimits;
use P5ych0\CardGames\Game\Score;
use P5ych0\CardGames\Game\ScoreValue;
use P5ych0\CardGames\Game\Viewer;
use P5ych0\CardGames\Input\Field;
use P5ych0\CardGames\Input\InputSchema;
use P5ych0\CardGames\Input\InputType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ProtocolValuesTest extends TestCase
{
    public function testParticipantMetadataAndIdentitySurviveSerialization(): void
    {
        $setup = new GameSetup([new Player('Alice', 'Аліса', 'human', 'red'), new Player('bot', 'Robot', 'external-bot', 'blue')], ['variant' => 'test']);
        $restored = GameSetup::fromArray($setup->toArray());
        self::assertSame($setup->toArray(), $restored->toArray());
        self::assertSame('external-bot', $restored->player('bot')->controller);
        self::assertSame('red', $restored->player('Alice')->team);
        $identity = new ModelIdentity('test', 'variant', '1.2', 3, 'catalog-2026');
        self::assertSame($identity->toArray(), ModelIdentity::fromArray($identity->toArray())->toArray());
    }

    public function testExactScoresTiesAndSeparateAwardsArePresentedWithoutInferringWinners(): void
    {
        $view = new GameView('Results', 'match-end', GameStatus::Finished, ['Model order is authoritative.'], scores: [
            new Score('red', 'Red', 'match', ['Penalty' => new ScoreValue(-7, 3)]),
            new Score('blue', 'Blue', 'match', ['Points' => new ScoreValue(100)]),
        ], result: new GameResult(
            'draw',
            'Teams share the result.',
            ['red', 'blue'],
            ranking: [['red', 'blue']],
            awards: ['main-pot' => ['red'], 'side-pot' => ['blue']]
        ));
        $output = (new TextRenderer())->render($view, 12);
        self::assertStringContainsString('Penalty=-7/3', $output);
        self::assertStringContainsString('Points=100', $output);
        self::assertStringContainsString('Winners: red, blue', $output);
        self::assertStringContainsString('Rank 1: red, blue', $output);
        self::assertStringNotContainsString('Rank 2:', $output);
        self::assertStringContainsString('main-pot: red', $output);
        self::assertStringContainsString('side-pot: blue', $output);
        self::assertLessThan(strpos($output, 'Blue [match]'), strpos($output, 'Red [match]'));
        self::assertStringContainsString('Session aborted.', (new TextRenderer())->render(
            new GameView('Stopped', 'end', GameStatus::Aborted, [], result: new GameResult('aborted', 'Model aborted.')),
            0
        ));
    }

    public function testAdapterCannotSilentlyIgnoreUnsupportedCapabilities(): void
    {
        $definition = new GameDefinition(
            new ModelIdentity('timed', 'race', '1', 1, 'none'),
            'Timed',
            new PlayerLimits(2, 2, 2),
            requiredCapabilities: ['real-time-input']
        );
        $definition->requireCapabilities(['real-time-input', 'actor-selection']);
        $this->expectException(DomainException::class);
        $definition->requireCapabilities(['actor-selection']);
    }

    #[DataProvider('invalidValues')]
    public function testInvalidPublicValuesAreRejected(Closure $make): void
    {
        $this->expectException(InvalidArgumentException::class);
        $make();
    }

    public static function invalidValues(): array
    {
        return [...self::invalidPlayers(), ...self::invalidDefinitions(), ...self::invalidScoresAndViews()];
    }

    private static function invalidPlayers(): array
    {
        return [
            [static fn (): PlayerLimits => new PlayerLimits(0, 2, 1)],
            [static fn (): PlayerLimits => new PlayerLimits(3, 2, 3)],
            [static fn (): PlayerLimits => new PlayerLimits(1, 4, 2, [])],
            [static fn (): PlayerLimits => new PlayerLimits(1, 4, 2, [2, 2])],
            [static fn (): PlayerLimits => new PlayerLimits(1, 4, 2, ['2'])],
            [static fn (): PlayerLimits => new PlayerLimits(1, 4, 2, [2, 5])],
            [static fn (): PlayerLimits => new PlayerLimits(1, 4, 3, [2, 4])],
            [static fn (): PlayerLimits => new PlayerLimits(1, 4, 5)],
            [static fn (): GameSetup => new GameSetup([])],
            [static fn (): GameSetup => new GameSetup(['p1'])],
            [static fn (): GameSetup => new GameSetup([new Player('p1', 'One'), new Player('p1', 'Two')])],
            [static fn (): GameSetup => GameSetup::numbered(0)],
            [static fn (): GameSetup => GameSetup::numbered(1001)],
            [static fn (): GameSetup => GameSetup::fromArray(['players' => 'bad', 'options' => []])],
            [static fn (): GameSetup => GameSetup::fromArray(['players' => ['bad'], 'options' => []])],
            [static fn (): Player => Player::fromArray(['id' => 1, 'name' => 'One', 'controller' => 'human', 'team' => null])],
            [static fn (): Player => Player::fromArray(['id' => 'p1', 'name' => 'One', 'controller' => 'human', 'team' => 1])],
            [static fn (): Player => new Player('9bad', 'One')],
            [static fn (): Player => new Player('p1', '')],
            [static fn (): Player => new Player('p1', "secret\nline")],
            [static fn (): Viewer => new Viewer('')],
            [static fn (): GameCommand => new GameCommand('p1', 'act', -1)],
        ];
    }

    private static function invalidDefinitions(): array
    {
        $identity = new ModelIdentity('model', 'rules', '1', 1, 'catalog');
        $limits = new PlayerLimits(1, 2, 1);
        $field = new Field('as', 'Reserved', InputType::Text);

        return [
            [static fn (): ModelIdentity => new ModelIdentity('model', 'rules', '1', 0, 'catalog')],
            [static fn (): ModelIdentity => ModelIdentity::fromArray(array_replace($identity->toArray(), ['rules_version' => 1]))],
            [static fn (): ModelIdentity => ModelIdentity::fromArray(array_replace($identity->toArray(), ['state_version' => '1']))],
            [static fn (): ActionDefinition => new ActionDefinition('q', 'Quit')],
            [static fn (): ActionDefinition => new ActionDefinition('quit', 'Quit')],
            [static fn (): ActionDefinition => new ActionDefinition('act', 'Action', new InputSchema($field))],
            [static fn (): GameDefinition => new GameDefinition($identity, 'Model', $limits, new InputSchema($field))],
            [static fn (): GameDefinition => new GameDefinition($identity, 'Model', $limits, rules: ['bad' => 1])],
            [static fn (): GameDefinition => new GameDefinition($identity, 'Model', $limits, requiredCapabilities: [1])],
            [static fn (): GameDefinition => new GameDefinition($identity, 'Model', $limits, requiredCapabilities: ['a', 'a'])],
        ];
    }

    private static function invalidScoresAndViews(): array
    {
        $result = new GameResult('done', 'Complete.');

        return [
            [static fn (): ScoreValue => new ScoreValue(1, 0)],
            [static fn (): Score => new Score('p1', 'One', 'match', ['bad' => 1])],
            [static fn (): GameResult => new GameResult('done', 'Done', ['p1'], ['p1'])],
            [static fn (): GameResult => new GameResult('done', 'Done', ranking: [['p1'], ['p1']])],
            [static fn (): GameResult => new GameResult('done', 'Done', ranking: [[]])],
            [static fn (): GameResult => new GameResult('done', 'Done', ranking: ['bad'])],
            [static fn (): GameResult => new GameResult('done', 'Done', awards: ['pot' => 'bad'])],
            [static fn (): GameResult => new GameResult('done', 'Done', winners: ['key' => 'p1'])],
            [static fn (): GameView => new GameView('Game', 'end', GameStatus::Finished, [])],
            [static fn (): GameView => new GameView('Game', 'end', GameStatus::Finished, [], [new ActionDefinition('act', 'Act')], result: $result)],
            [static fn (): GameView => new GameView('Game', 'play', GameStatus::Active, [], result: $result)],
            [static fn (): GameView => new GameView('Game', 'play', GameStatus::Active, [1])],
            [static fn (): GameView => new GameView('Game', 'play', GameStatus::Active, ['key' => 'line'])],
            [static fn (): GameView => new GameView('Game', 'play', GameStatus::Active, [], ['not-an-action'])],
            [static fn (): GameView => new GameView(
                'Game',
                'play',
                GameStatus::Active,
                [],
                [new ActionDefinition('act', 'One'), new ActionDefinition('act', 'Two')]
            )],
            [static fn (): GameView => new GameView('Game', 'play', GameStatus::Active, [], scores: [1])],
        ];
    }

}
