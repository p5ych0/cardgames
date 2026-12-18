<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Table;

use P5ych0\CardGames\Game\ActionDefinition;
use P5ych0\CardGames\Game\GameView;
use P5ych0\CardGames\Game\Score;
use P5ych0\CardGames\Game\ScoreValue;
use P5ych0\CardGames\Input\Field;

final readonly class GamePresentation
{
    public function describe(GameView $view): array
    {
        return ['title' => $view->title, 'phase' => $view->phase, 'status' => $view->status->value, 'lines' => $view->lines,
            'actions' => array_map($this->action(...), array_values($view->actions)),
            'scores' => array_map($this->score(...), $view->scores), 'structured' => $view->structured?->toArray(),
            'round' => $view->round === null ? null : ['number' => $view->round->number, 'next_players' => $view->round->nextPlayers,
                'requires_ready' => $view->round->requiresReady],
            'result' => $view->result === null ? null : ['outcome' => $view->result->outcome, 'description' => $view->result->description,
                'winners' => $view->result->winners, 'losers' => $view->result->losers, 'ranking' => $view->result->ranking,
                'awards' => $view->result->awards]];
    }

    private function action(ActionDefinition $action): array
    {
        return ['id' => $action->id, 'label' => $action->label, 'fields' => array_map($this->field(...), array_values($action->input->fields))];
    }

    private function field(Field $field): array
    {
        return ['name' => $field->name, 'label' => $field->label, 'type' => $field->type->value, 'required' => $field->required,
            'default' => $field->default, 'minimum' => $field->minimum, 'maximum' => $field->maximum, 'choices' => $field->choices];
    }

    private function score(Score $score): array
    {
        return ['subject' => $score->subject, 'label' => $score->label, 'scope' => $score->scope,
            'components' => array_map(static fn (ScoreValue $value): array =>
                ['numerator' => $value->numerator, 'denominator' => $value->denominator], $score->components)];
    }
}
