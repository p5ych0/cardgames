<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Table;

use DomainException;
use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Game\InitialStacks;
use P5ych0\CardGames\Game\Player;

/** Sorted physical seats are frozen to p1, p2, ... for one match only. */
final readonly class MatchRoster
{
    public array $seats;

    public function __construct(array $seats)
    {
        $this->seats = (new SeatRoster($seats))->all();
        if ($this->seats === []) {
            throw new DomainException('A match requires occupied seats.');
        }
    }

    public function local(string $playerId): string
    {
        foreach ($this->seats as $index => $seat) {
            if ($seat->playerId === $playerId) {
                return 'p' . ($index + 1);
            }
        }

        throw new DomainException('The player does not belong to this match.');
    }

    public function seat(string $local): Seat
    {
        foreach ($this->seats as $index => $seat) {
            if ($local === 'p' . ($index + 1)) {
                return $seat;
            }
        }

        throw new DomainException('Unknown local participant.');
    }

    public function setup(TableConfig $config): GameSetup
    {
        $players = [];
        $amounts = [];
        foreach ($this->seats as $index => $seat) {
            $players[] = new Player('p' . ($index + 1), $seat->displayName);
            $amounts['p' . ($index + 1)] = $config->funding->choose($seat->buyIn);
        }

        return new GameSetup($players, $config->options, $config->profile === 'holdem' ? new InitialStacks($amounts) : null);
    }

    public function mapping(): array
    {
        $mapping = [];
        foreach ($this->seats as $index => $seat) {
            $mapping['p' . ($index + 1)] = ['player_id' => $seat->playerId, 'seat' => $seat->number];
        }

        return $mapping;
    }
}
