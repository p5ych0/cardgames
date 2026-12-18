<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Table;

use InvalidArgumentException;
use P5ych0\CardGames\Support\ScalarData;
use P5ych0\CardGames\Support\Validate;
use SensitiveParameter;

final readonly class TableCommand
{
    public array $arguments;

    public function __construct(public string $tableId, public int $expectedRevision, public TableOperation $operation,
        #[SensitiveParameter] array $arguments = [])
    {
        if ($operation === TableOperation::Join) {
            $arguments += ['buy_in' => null];
        }
        $this->arguments = ScalarData::copy($arguments);
        Identifiers::require($tableId);
        if ($expectedRevision < 0) {
            throw new InvalidArgumentException('A nonnegative table revision is required.');
        }
        $fields = match ($operation) {
            TableOperation::Join => ['seat' => 'positive', 'invite' => 'nullable-string', 'buy_in' => 'nullable-positive'],
            TableOperation::Act => ['session_id' => 'string', 'session_revision' => 'integer', 'action' => 'string', 'arguments' => 'array'],
            TableOperation::ReadyNext => ['session_id' => 'string', 'round' => 'positive'],
            TableOperation::Revoke => ['invitation_id' => 'string'],
            default => [],
        };
        Validate::keys($arguments, array_keys($fields));
        foreach ($fields as $field => $type) {
            if (!$this->valid($arguments[$field], $type)) {
                throw new InvalidArgumentException('Invalid table command argument: ' . $field);
            }
        }
    }

    private function valid(mixed $value, string $type): bool
    {
        return match ($type) {
            'positive' => is_int($value) && $value > 0,
            'integer' => is_int($value) && $value >= 0,
            'string' => is_string($value) && $value !== '',
            'nullable-string' => $value === null || is_string($value),
            'nullable-positive' => $value === null || (is_int($value) && $value > 0),
            'array' => is_array($value),
            default => false,
        };
    }
}
