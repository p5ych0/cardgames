<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\Holdem;

use InvalidArgumentException;
use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Game\InitialStacks;
use P5ych0\CardGames\Games\Common\Seats;
use P5ych0\CardGames\Input\InputSchema;

final readonly class HoldemSetup
{
    public function normalize(GameSetup $setup, InputSchema $schema, bool $defaults): GameSetup
    {
        $stacks = $setup->initialStacks;
        if (!$defaults && $stacks === null) {
            throw new InvalidArgumentException('A saved Holdem setup requires initial stacks.');
        }
        if ($stacks !== null && !array_key_exists('stack', $setup->options)) {
            $schema = new InputSchema(...array_values(array_diff_key($schema->fields, ['stack' => true])));
        }
        $options = $schema->normalize($setup->options, $defaults);
        $amounts = [];
        foreach (Seats::ids($setup) as $id) {
            $amounts[$id] = $stacks?->amount($id) ?? $options['stack'];
            if ((isset($options['stack']) && $options['stack'] !== $amounts[$id]) || $amounts[$id] < $options['big-blind']) {
                throw new InvalidArgumentException('Initial stacks must agree with an explicit stack and cover the big blind.');
            }
        }
        if ($options['small-blind'] >= $options['big-blind']) {
            throw new InvalidArgumentException('The small blind must be less than the big blind.');
        }

        return new GameSetup($setup->players, $options, new InitialStacks($amounts));
    }
}
