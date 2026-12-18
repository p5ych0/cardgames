<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Console;

use InvalidArgumentException;
use P5ych0\CardGames\Game\ActionDefinition;

final class ActionPrompt
{
    /** @param callable(): ?string $read
     *  @param callable(string): void $write
     */
    public function collect(ActionDefinition $action, callable $read, callable $write): ?array
    {
        $values = [];
        foreach ($action->input->fields as $name => $field) {
            foreach ($field->choices as $id => $label) {
                $write('  ' . $id . ' - ' . $label . "\n");
            }
            while (true) {
                $default = $field->default === null ? '' : ', default ' . json_encode($field->default, JSON_THROW_ON_ERROR);
                $write($field->label . ' (' . $field->type->value . $default . '; /cancel to leave): ');
                $line = $read();
                if ($line === null || trim($line) === '/cancel') {
                    return null;
                }
                $raw = rtrim($line, "\r\n");
                if ($raw === '' && ($field->default !== null || !$field->required)) {
                    if ($field->default !== null) {
                        $values[$name] = $field->default;
                    }
                    break;
                }
                try {
                    $values[$name] = $field->decode($raw);
                    break;
                } catch (InvalidArgumentException $error) {
                    $write($error->getMessage() . "\n");
                }
            }
        }

        return $action->input->normalize($values);
    }
}
