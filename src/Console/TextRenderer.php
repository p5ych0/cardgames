<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Console;

use P5ych0\CardGames\Game\GameDefinition;
use P5ych0\CardGames\Game\GameStatus;
use P5ych0\CardGames\Game\GameView;

final class TextRenderer
{
    public function render(GameView $view, int $revision): string
    {
        $lines = [$view->title, 'Revision: ' . $revision,
            'Phase: ' . $view->phase . ' | Status: ' . $view->status->value, ...$view->lines];
        foreach ($view->scores as $score) {
            $components = [];
            foreach ($score->components as $name => $value) {
                $components[] = $name . '=' . $value->text();
            }
            $lines[] = $score->label . ' [' . $score->scope . ']: ' . implode(', ', $components);
        }
        if ($view->result !== null) {
            $lines[] = $view->status === GameStatus::Aborted ? 'Session aborted.' : 'Session complete.';
            $lines[] = $view->result->outcome . ': ' . $view->result->description;
            foreach (['Winners' => $view->result->winners, 'Losers' => $view->result->losers] as $label => $subjects) {
                if ($subjects !== []) {
                    $lines[] = $label . ': ' . implode(', ', $subjects);
                }
            }
            foreach ($view->result->ranking as $index => $group) {
                $lines[] = 'Rank ' . ($index + 1) . ': ' . implode(', ', $group);
            }
            foreach ($view->result->awards as $award => $recipients) {
                $lines[] = $award . ': ' . implode(', ', $recipients);
            }
        }
        $number = 1;
        foreach ($view->actions as $action) {
            $lines[] = $number++ . '. ' . $action->label . ' [' . $action->id . ']';
        }

        return implode("\n", $lines) . "\n";
    }

    public function definition(GameDefinition $definition): string
    {
        $identity = $definition->identity;
        $players = $definition->players;
        $lines = [$definition->title, 'Model: ' . $identity->id,
            'Ruleset: ' . $identity->ruleset . ' @ ' . $identity->rulesVersion,
            'State schema: ' . $identity->stateVersion . ' | Catalog: ' . $identity->catalogVersion,
            'Players: ' . $players->minimum . '..' . $players->maximum . ' | Default: ' . $players->default];
        if ($players->allowed !== null) {
            $lines[] = 'Allowed player counts: ' . implode(', ', $players->allowed);
        }
        foreach ($definition->rules as $label => $description) {
            $lines[] = $label . ': ' . $description;
        }
        foreach ($definition->options->fields as $field) {
            $lines[] = '--' . $field->name . ' (' . $field->type->value . '): ' . $field->label
                . ($field->default === null ? '' : ' | Default: ' . json_encode($field->default, JSON_THROW_ON_ERROR));
            if ($field->minimum !== null || $field->maximum !== null) {
                $lines[] = '  Bounds: ' . ($field->minimum ?? 'none') . '..' . ($field->maximum ?? 'none');
            }
            foreach ($field->choices as $id => $label) {
                $lines[] = '  ' . $id . ' - ' . $label;
            }
        }
        $lines[] = 'Required adapter capabilities: ' . implode(', ', $definition->requiredCapabilities);

        return implode("\n", $lines) . "\n";
    }
}
