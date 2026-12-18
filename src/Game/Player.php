<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Game;

use InvalidArgumentException;
use P5ych0\CardGames\Support\Validate;

final readonly class Player
{
    public function __construct(
        public string $id,
        public string $name,
        public string $controller = 'human',
        public ?string $team = null,
    ) {
        Validate::id($id);
        Validate::text($name);
        Validate::id($controller);
        if ($team !== null) {
            Validate::id($team);
        }
    }

    public function toArray(): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'controller' => $this->controller, 'team' => $this->team];
    }

    public static function fromArray(array $value): self
    {
        Validate::keys($value, ['id', 'name', 'controller', 'team']);
        if (!is_string($value['id']) || !is_string($value['name']) || !is_string($value['controller'])
            || ($value['team'] !== null && !is_string($value['team']))
        ) {
            throw new InvalidArgumentException('Invalid participant.');
        }

        return new self($value['id'], $value['name'], $value['controller'], $value['team']);
    }
}
