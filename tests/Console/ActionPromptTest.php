<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Console;

use P5ych0\CardGames\Console\ActionPrompt;
use P5ych0\CardGames\Game\ActionDefinition;
use P5ych0\CardGames\Input\Field;
use P5ych0\CardGames\Input\InputSchema;
use P5ych0\CardGames\Input\InputType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ActionPromptTest extends TestCase
{
    public function testTypedPromptsRetryInvalidInputAndPreserveOptionalDefaults(): void
    {
        $action = new ActionDefinition('bid', 'Bid', new InputSchema(
            new Field('amount', 'Amount', InputType::Integer, minimum: 1, maximum: 4),
            new Field('ready', 'Ready', InputType::Boolean, default: true),
            new Field('cards', 'Cards', InputType::Choices, choices: ['a' => 'First slot', 'b' => 'Second slot']),
            new Field('note', 'Note', InputType::Text, required: false),
        ));
        $input = ['secret-invalid', '9', "2\n", '', "a,b\r\n", ''];
        $output = '';
        $values = (new ActionPrompt())->collect(
            $action,
            static function () use (&$input): ?string {
                return array_shift($input);
            },
            static function (string $text) use (&$output): void {
                $output .= $text;
            }
        );
        self::assertSame(['amount' => 2, 'ready' => true, 'cards' => ['a', 'b']], $values);
        self::assertStringContainsString('Invalid value for amount.', $output);
        self::assertStringContainsString('outside the allowed bounds', $output);
        self::assertStringContainsString('a - First slot', $output);
        self::assertStringNotContainsString('secret-invalid', $output);
    }

    #[DataProvider('cancelInputs')]
    public function testCancellationOrEofDropsAllCollectedFields(array $input): void
    {
        $action = new ActionDefinition('act', 'Act', new InputSchema(
            new Field('first', 'First', InputType::Text),
            new Field('second', 'Second', InputType::Text)
        ));
        self::assertNull((new ActionPrompt())->collect(
            $action,
            static function () use (&$input): ?string {
                return array_shift($input);
            },
            static function (string $text): void {
            }
        ));
    }

    public static function cancelInputs(): array
    {
        return [[[]], [['chosen']], [['chosen', '/cancel']], [[' /cancel ']]];
    }
}
