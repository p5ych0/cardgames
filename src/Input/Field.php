<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Input;

use InvalidArgumentException;
use P5ych0\CardGames\Support\Validate;

final readonly class Field
{
    /** @param array<string, string> $choices Allowed value => public label. */
    public function __construct(
        public string $name,
        public string $label,
        public InputType $type,
        public bool $required = true,
        public mixed $default = null,
        public ?int $minimum = null,
        public ?int $maximum = null,
        public array $choices = [],
    ) {
        Validate::id($name);
        Validate::text($label);
        if ($minimum !== null && $maximum !== null && $minimum > $maximum) {
            throw new InvalidArgumentException('Invalid input bounds.');
        }
        $choiceType = $type === InputType::Choice || $type === InputType::Choices;
        if ($choiceType !== ($choices !== [])) {
            throw new InvalidArgumentException('Choice inputs require choices; other inputs cannot have choices.');
        }
        if (($minimum !== null || $maximum !== null) && in_array($type, [InputType::Boolean, InputType::Choice], true)) {
            throw new InvalidArgumentException('Bounds are not applicable to this input type.');
        }
        foreach ($choices as $value => $title) {
            Validate::text((string) $value);
            if (str_contains((string) $value, ',') || trim((string) $value) !== (string) $value
                || $value === '/cancel' || !is_string($title)
            ) {
                throw new InvalidArgumentException('Choice IDs cannot contain commas, surrounding whitespace or /cancel; labels must be strings.');
            }
            Validate::text($title);
        }
        if ($default !== null) {
            $this->validate($default);
        }
    }

    public function validate(mixed $value): mixed
    {
        $valid = match ($this->type) {
            InputType::Text => is_string($value) && mb_check_encoding($value, 'UTF-8')
                && preg_match('/[\x00-\x1f\x7f]/', $value) !== 1,
            InputType::Integer => is_int($value),
            InputType::Boolean => is_bool($value),
            InputType::Choice => is_string($value) && array_key_exists($value, $this->choices),
            InputType::Choices => $this->validChoices($value),
        };
        if (!$valid) {
            throw new InvalidArgumentException('Invalid value for ' . $this->name . '.');
        }
        $measure = match ($this->type) {
            InputType::Text => mb_strlen($value, 'UTF-8'),
            InputType::Integer => $value,
            InputType::Choices => count($value),
            default => null,
        };
        if ($measure !== null && (($this->minimum !== null && $measure < $this->minimum)
            || ($this->maximum !== null && $measure > $this->maximum))
        ) {
            throw new InvalidArgumentException('Value outside the allowed bounds for ' . $this->name . '.');
        }

        return $value;
    }

    public function decode(string $raw): mixed
    {
        $value = match ($this->type) {
            InputType::Integer => filter_var($raw, FILTER_VALIDATE_INT),
            InputType::Boolean => match (strtolower($raw)) {
                'true', 'yes', '1' => true,
                'false', 'no', '0' => false,
                default => null,
            },
            InputType::Choices => $raw === '' ? [] : array_map('trim', explode(',', $raw)),
            default => $raw,
        };

        return $this->validate($value);
    }

    private function validChoices(mixed $value): bool
    {
        if (!is_array($value) || !array_is_list($value)) {
            return false;
        }
        foreach ($value as $choice) {
            if (!is_string($choice) || !array_key_exists($choice, $this->choices)) {
                return false;
            }
        }

        return count(array_unique($value)) === count($value);
    }
}
