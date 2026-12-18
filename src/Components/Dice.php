<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Components;

use InvalidArgumentException;
use P5ych0\CardGames\Runtime\RandomStream;

/** An optional model component. Use the session stream so rejected commands also roll back rolls. */
final readonly class Dice
{
    public function __construct(private RandomStream $random)
    {
    }

    /** @return list<int> */
    public function roll(int $sides = 6, int $count = 1): array
    {
        if ($sides < 2 || $sides > 2147483647) {
            throw new InvalidArgumentException('A die needs 2 to 2147483647 sides.');
        }
        $this->requireCount($count);
        $rolls = [];
        for ($index = 0; $index < $count; ++$index) {
            $rolls[] = $this->random->integer(1, $sides);
        }

        return $rolls;
    }

    /** Repeated faces provide integer weights; order and multiplicity are part of the ruleset.
     * @param list<int|string> $faces
     * @return list<int|string>
     */
    public function faces(array $faces, int $count = 1): array
    {
        if (!array_is_list($faces) || count($faces) < 2 || count($faces) > 10000) {
            throw new InvalidArgumentException('Provide 2 to 10000 die faces.');
        }
        foreach ($faces as $face) {
            if (!is_int($face) && (!is_string($face) || $face === '' || !mb_check_encoding($face, 'UTF-8'))) {
                throw new InvalidArgumentException('Faces must be integer or nonempty UTF-8 values.');
            }
        }
        $this->requireCount($count);
        $rolls = [];
        for ($index = 0; $index < $count; ++$index) {
            $rolls[] = $faces[$this->random->integer(0, count($faces) - 1)];
        }

        return $rolls;
    }

    private function requireCount(int $count): void
    {
        if ($count < 1 || $count > 1000) {
            throw new InvalidArgumentException('Roll 1 to 1000 dice at a time.');
        }
    }
}
