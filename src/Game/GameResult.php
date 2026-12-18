<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Game;

use InvalidArgumentException;
use P5ych0\CardGames\Support\Validate;

final readonly class GameResult
{
    /** @param list<string> $winners
     *  @param list<string> $losers
     *  @param list<list<string>> $ranking Ordered groups of tied subjects.
     *  @param array<string, list<string>> $awards Award/pool ID => recipients.
     */
    public function __construct(
        public string $outcome,
        public string $description,
        public array $winners = [],
        public array $losers = [],
        public array $ranking = [],
        public array $awards = [],
    ) {
        Validate::id($outcome);
        Validate::text($description);
        Validate::ids($winners);
        Validate::ids($losers);
        if (array_intersect($winners, $losers) !== [] || !array_is_list($ranking)) {
            throw new InvalidArgumentException('Invalid result subjects or ranking.');
        }
        $ranked = [];
        foreach ($ranking as $group) {
            if (!is_array($group) || $group === []) {
                throw new InvalidArgumentException('Ranking groups must be nonempty lists.');
            }
            Validate::ids($group);
            $ranked = [...$ranked, ...$group];
        }
        Validate::ids($ranked);
        foreach ($awards as $id => $recipients) {
            if (!is_string($id) || !is_array($recipients)) {
                throw new InvalidArgumentException('Invalid award.');
            }
            Validate::id($id);
            Validate::ids($recipients);
        }
    }
}
