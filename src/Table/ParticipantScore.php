<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Table;

use InvalidArgumentException;
use P5ych0\CardGames\Game\ScoreValue;
use P5ych0\CardGames\Support\Validate;

final readonly class ParticipantScore
{
    /** @param array<string, ScoreValue> $components */
    public function __construct(public string $playerId, public string $scope, public array $components)
    {
        HouseAccount::requirePersonal($playerId);
        Validate::id($scope);
        foreach ($components as $name => $value) {
            if (!is_string($name) || !$value instanceof ScoreValue) {
                throw new InvalidArgumentException('Participant scores require named exact values.');
            }
            Validate::text($name);
        }
    }

    public function toArray(): array
    {
        return ['player_id' => $this->playerId, 'scope' => $this->scope,
            'components' => array_map(static fn (ScoreValue $value): array =>
                ['numerator' => $value->numerator, 'denominator' => $value->denominator], $this->components)];
    }
}
