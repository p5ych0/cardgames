<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Input;

use InvalidArgumentException;

final readonly class InputSchema
{
    /** @var array<string, Field> */
    public array $fields;

    public function __construct(Field ...$fields)
    {
        $indexed = [];
        foreach ($fields as $field) {
            if (isset($indexed[$field->name])) {
                throw new InvalidArgumentException('Input field names must be unique.');
            }
            $indexed[$field->name] = $field;
        }
        $this->fields = $indexed;
    }

    public function normalize(array $values, bool $defaults = true): array
    {
        $this->requireKnown($values);
        $result = [];
        foreach ($this->fields as $name => $field) {
            if (array_key_exists($name, $values)) {
                $result[$name] = $field->validate($values[$name]);
            } elseif ($defaults && $field->default !== null) {
                $result[$name] = $field->default;
            } elseif ($field->required || (!$defaults && $field->default !== null)) {
                throw new InvalidArgumentException('Missing input: ' . $name . '.');
            }
        }

        return $result;
    }

    /** @param array<string, string> $values */
    public function decode(array $values): array
    {
        $this->requireKnown($values);
        $decoded = [];
        foreach ($values as $name => $raw) {
            if (!is_string($raw)) {
                throw new InvalidArgumentException('Console input values must be strings.');
            }
            $decoded[$name] = $this->fields[$name]->decode($raw);
        }

        return $this->normalize($decoded);
    }

    private function requireKnown(array $values): void
    {
        if (array_diff_key($values, $this->fields) !== []) {
            throw new InvalidArgumentException('Unknown input field.');
        }
    }
}
