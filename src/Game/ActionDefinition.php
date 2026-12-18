<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Game;

use InvalidArgumentException;
use P5ych0\CardGames\Input\InputSchema;
use P5ych0\CardGames\Support\Validate;

final readonly class ActionDefinition
{
    public function __construct(public string $id, public string $label, public InputSchema $input = new InputSchema())
    {
        Validate::id($id);
        Validate::text($label);
        if (in_array($id, ['q', 'quit'], true)) {
            throw new InvalidArgumentException('q and quit are reserved terminal commands.');
        }
        if (array_intersect(array_keys($input->fields), ['as', 'revision']) !== []) {
            throw new InvalidArgumentException('Action fields cannot shadow actor or revision options.');
        }
    }
}
