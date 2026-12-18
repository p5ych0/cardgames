<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Game;

use InvalidArgumentException;
use P5ych0\CardGames\Input\InputSchema;
use P5ych0\CardGames\Support\ScalarData;
use P5ych0\CardGames\Support\Validate;

final readonly class GameSetup
{
    public array $players;
    public array $options;

    /** @param list<Player> $players */
    public function __construct(array $players, array $options = [], public ?InitialStacks $initialStacks = null)
    {
        if (!array_is_list($players) || $players === []) {
            throw new InvalidArgumentException('A nonempty participant roster is required.');
        }
        $ids = [];
        $roster = [];
        foreach ($players as $player) {
            if (!$player instanceof Player) {
                throw new InvalidArgumentException('The roster must contain Player values.');
            }
            $ids[] = $player->id;
            $roster[] = $player;
        }
        Validate::ids($ids);
        $initialStacks?->requireRoster($ids);
        $this->players = $roster;
        $this->options = ScalarData::copy($options);
    }

    public static function numbered(int $count, array $options = [], ?InitialStacks $initialStacks = null): self
    {
        if ($count < 1 || $count > 1000) {
            throw new InvalidArgumentException('The numbered-roster helper supports 1 to 1000 participants.');
        }

        return new self(array_map(static fn (int $n): Player => new Player('p' . $n, 'Player ' . $n), range(1, $count)), $options, $initialStacks);
    }

    public function normalizeOptions(InputSchema $schema, bool $defaults): self
    {
        if ($this->initialStacks !== null) {
            throw new InvalidArgumentException('This model does not support typed initial stacks.');
        }

        return new self($this->players, $schema->normalize($this->options, $defaults));
    }

    public function player(string $id): Player
    {
        foreach ($this->players as $player) {
            if ($player->id === $id) {
                return $player;
            }
        }

        throw new InvalidArgumentException('Unknown participant.');
    }

    public function toArray(): array
    {
        return ['players' => array_map(static fn (Player $player): array => $player->toArray(), $this->players),
            'options' => $this->options, 'initial_stacks' => $this->initialStacks?->amounts];
    }

    public static function fromArray(array $value): self
    {
        Validate::keys($value, ['players', 'options', 'initial_stacks']);
        if (!is_array($value['players']) || !array_is_list($value['players']) || !is_array($value['options'])) {
            throw new InvalidArgumentException('Invalid saved setup.');
        }
        $players = [];
        foreach ($value['players'] as $player) {
            if (!is_array($player)) {
                throw new InvalidArgumentException('Invalid saved participant.');
            }
            $players[] = Player::fromArray($player);
        }

        return new self($players, $value['options'], $value['initial_stacks'] === null ? null : new InitialStacks($value['initial_stacks']));
    }
}
