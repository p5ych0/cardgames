<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\TwentyOne;

use InvalidArgumentException;
use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Games\Common\Seats;
use P5ych0\CardGames\Games\Common\State;

final readonly class BankCoverage
{
    public function __construct(private GameSetup $setup, private bool $blackjack)
    {
    }

    public function guaranteed(): bool
    {
        return $this->setup->options['bank-policy'] === 'reserve_minimum_for_pending_seats';
    }

    public function validateSetup(): void
    {
        if (!$this->guaranteed()) {
            return;
        }
        $count = count($this->setup->players) - (int) !$this->blackjack;
        $bankHalf = 2 * $this->setup->options[$this->blackjack ? 'bank' : 'stack'];
        if ($bankHalf < $this->minimumCover() * $count) {
            throw new InvalidArgumentException('options.bank-policy requires minimum coverage for every funded seat.');
        }
    }

    public function funded(array $balances): array
    {
        $minimum = 2 * $this->setup->options['min-bet'];

        return array_values(array_filter(Seats::ids($this->setup), static fn (string $id): bool => $balances[Seats::wallet($id)] >= $minimum));
    }

    public function bankers(array $balances): array
    {
        $funded = $this->funded($balances);
        if (count($funded) < 2) {
            return [];
        }
        $minimum = $this->minimumCover() * ($this->guaranteed() ? count($funded) - 1 : 1);

        return array_values(array_filter($funded, static fn (string $id): bool => $balances[Seats::wallet($id)] >= $minimum));
    }

    public function canContinue(array $balances, string $banker): bool
    {
        if ($this->blackjack) {
            $funded = $this->funded($balances);

            return $funded !== [] && $balances['bank'] >= $this->minimumCover() * ($this->guaranteed() ? count($funded) : 1);
        }
        $bankers = $this->bankers($balances);

        return $this->setup->options['rotate-bank'] ? $bankers !== [] : in_array($banker, $bankers, true);
    }

    public function pendingCover(array $balances, array $pending, string $actor): int
    {
        if (!$this->guaranteed()) {
            return 0;
        }
        $position = array_search($actor, $pending, true);
        $later = $position === false ? [] : array_slice($pending, $position + 1);

        return count(array_intersect($later, $this->funded($balances))) * $this->minimumCover();
    }

    public function validateRecord(array $record): void
    {
        if (!$this->guaranteed()) {
            return;
        }
        $balances = $record['before'];
        $ids = Seats::ids($this->setup);
        $banker = $record['banker'];
        $order = $this->blackjack ? $ids : array_values(array_diff(Seats::after($ids, $banker), [$banker]));
        $free = $balances[$this->blackjack ? 'bank' : Seats::wallet($banker)];
        State::require($free >= count(array_intersect($order, $this->funded($balances))) * $this->minimumCover());
        foreach ($order as $id) {
            if ($record['hands'][$id] === []) {
                continue;
            }
            $base = BankingValidation::baseStake($record['hands'][$id][0], $this->setup->options);
            $cover = intdiv($base, 2) * ($this->blackjack ? 3 : 2);
            State::require($cover <= $free - $this->pendingCover($balances, $order, $id));
            $free -= $cover;
        }
    }

    private function minimumCover(): int
    {
        return ($this->blackjack ? 3 : 2) * $this->setup->options['min-bet'];
    }
}
