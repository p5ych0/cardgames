<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Input;

use Closure;
use InvalidArgumentException;
use P5ych0\CardGames\Input\Field;
use P5ych0\CardGames\Input\InputSchema;
use P5ych0\CardGames\Input\InputType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class InputSchemaTest extends TestCase
{
    private function schema(): InputSchema
    {
        return new InputSchema(
            new Field('title', 'Title', InputType::Text, minimum: 2, maximum: 5),
            new Field('bid', 'Bid', InputType::Integer, minimum: -2, maximum: 9),
            new Field('ready', 'Ready', InputType::Boolean, default: false),
            new Field('suit', 'Suit', InputType::Choice, default: 'oak', choices: ['oak' => 'Oak', 'leaf' => 'Leaf']),
            new Field('cards', 'Cards', InputType::Choices, minimum: 1, maximum: 2, choices: ['a' => 'First', 'b' => 'Second', 'c' => 'Third']),
            new Field('note', 'Optional note', InputType::Text, required: false),
        );
    }

    public function testDecodePreservesTypesDefaultsAndUnicode(): void
    {
        self::assertSame(
            ['title' => 'Дуб', 'bid' => -2, 'ready' => false, 'suit' => 'oak', 'cards' => ['a', 'b']],
            $this->schema()->decode(['title' => 'Дуб', 'bid' => '-2', 'cards' => 'a, b'])
        );
        self::assertSame(
            ['title' => 'Туз', 'bid' => 9, 'ready' => true, 'suit' => 'leaf', 'cards' => ['c'], 'note' => ''],
            $this->schema()->normalize(['title' => 'Туз', 'bid' => 9, 'ready' => true, 'suit' => 'leaf', 'cards' => ['c'], 'note' => ''])
        );
        self::assertSame([], (new Field('cards', 'Cards', InputType::Choices, choices: ['a' => 'First']))->decode(''));
        self::assertSame('0', (new Field('choice', 'Choice', InputType::Choice, choices: ['0' => 'Zero']))->decode('0'));
    }

    #[DataProvider('booleans')]
    public function testBooleanConsoleForms(string $raw, bool $expected): void
    {
        self::assertSame($expected, (new Field('flag', 'Flag', InputType::Boolean))->decode($raw));
    }

    public static function booleans(): array
    {
        return [['true', true], ['YES', true], ['1', true], ['false', false], ['No', false], ['0', false]];
    }

    #[DataProvider('invalidInputs')]
    public function testUnknownMistypedAndOutOfBoundsInputsAreRejected(array $changes): void
    {
        $values = array_replace(['title' => 'Oak', 'bid' => 1, 'cards' => ['a']], $changes);
        $this->expectException(InvalidArgumentException::class);
        $this->schema()->normalize($values);
    }

    public static function invalidInputs(): array
    {
        return [[['title' => 'x']], [['title' => 'longer']], [['title' => "a\nb"]], [['title' => "\xFF"]],
            [['title' => 12]], [['bid' => '1']], [['bid' => 1.0]], [['bid' => -3]], [['bid' => 10]],
            [['ready' => 'true']], [['suit' => 'unknown']], [['cards' => 'a']], [['cards' => ['a', 'a']]],
            [['cards' => ['a', 'b', 'c']]], [['cards' => []]], [['cards' => ['no']]], [['cards' => [1]]],
            [['cards' => ['key' => 'a']]], [['unknown' => 'secret']]];
    }

    #[DataProvider('invalidConsoleInputs')]
    public function testMalformedConsoleValuesAreRejected(array $values): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->schema()->decode(array_replace(['title' => 'Oak', 'bid' => '1', 'cards' => 'a'], $values));
    }

    public static function invalidConsoleInputs(): array
    {
        return [[['bid' => '1.5']], [['bid' => '01']], [['bid' => str_repeat('9', 30)]], [['bid' => 1]],
            [['ready' => 'maybe']], [['cards' => 'a,,b']], [['unknown' => 'secret']]];
    }

    public function testMissingInputsAndMissingSavedDefaultsAreRejected(): void
    {
        foreach ([true, false] as $defaults) {
            try {
                $this->schema()->normalize($defaults ? [] : ['title' => 'Oak', 'bid' => 1, 'cards' => ['a']], $defaults);
                self::fail('Missing field accepted.');
            } catch (InvalidArgumentException $error) {
                self::assertStringContainsString('Missing input:', $error->getMessage());
            }
        }
    }

    #[DataProvider('invalidDefinitions')]
    public function testInvalidDefinitionsFailAtRegistration(Closure $make): void
    {
        $this->expectException(InvalidArgumentException::class);
        $make();
    }

    public static function invalidDefinitions(): array
    {
        return [
            [static fn (): Field => new Field('bad', 'Bad', InputType::Integer, minimum: 3, maximum: 1)],
            [static fn (): Field => new Field('bad', 'Bad', InputType::Choice)],
            [static fn (): Field => new Field('bad', 'Bad', InputType::Text, choices: ['a' => 'A'])],
            [static fn (): Field => new Field('bad', 'Bad', InputType::Boolean, minimum: 0)],
            [static fn (): Field => new Field('bad', 'Bad', InputType::Choice, maximum: 1, choices: ['a' => 'A'])],
            [static fn (): Field => new Field('bad', 'Bad', InputType::Choice, choices: ['a,b' => 'A'])],
            [static fn (): Field => new Field('bad', 'Bad', InputType::Choice, choices: [' a' => 'A'])],
            [static fn (): Field => new Field('bad', 'Bad', InputType::Choice, choices: ['/cancel' => 'A'])],
            [static fn (): Field => new Field('bad', 'Bad', InputType::Choice, choices: ['a' => 1])],
            [static fn (): Field => new Field('bad', 'Bad', InputType::Integer, default: '1')],
            [static fn (): InputSchema => new InputSchema(new Field('same', 'One', InputType::Text), new Field('same', 'Two', InputType::Text))],
        ];
    }
}
