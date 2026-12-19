<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Table;

use InvalidArgumentException;
use P5ych0\CardGames\Support\Validate;

final readonly class SettlementPlan
{
    /** @param list<SettlementEntry> $entries @param list<ParticipantScore> $scores */
    public function __construct(
        public MatchContext $match,
        public TableMode $mode,
        public string $outcome,
        public int $completedAt,
        public array $entries = [],
        public array $scores = [],
    ) {
        Validate::id($outcome);
        if ($completedAt < $match->startedAt || !array_is_list($entries) || !array_is_list($scores)
            || ($mode === TableMode::ScoreOnly && $entries !== [])
        ) {
            throw new InvalidArgumentException('Invalid settlement timeline, entries or accounting mode.');
        }
        foreach ($scores as $score) {
            if (!$score instanceof ParticipantScore) {
                throw new InvalidArgumentException('Settlement points must use exact structured scores.');
            }
        }
        $this->validateEntries();
    }

    private function validateEntries(): void
    {
        $initial = new FundingAmount('CHIP', 0);
        $returned = new FundingAmount('CHIP', 0);
        $participants = $reserves = $subjects = [];
        $banks = 0;
        foreach ($this->entries as $entry) {
            if (!$entry instanceof SettlementEntry || isset($participants[$entry->participationId])
                || (($this->mode === TableMode::ProfileReserved) !== ($entry->reservationId !== null))
                || ($entry->reservationId !== null && isset($reserves[$entry->reservationId]))
            ) {
                throw new InvalidArgumentException('Duplicate or mismatched settlement participation.');
            }
            $subject = $entry->playerId;
            if (isset($subjects[$subject])) {
                throw new InvalidArgumentException('A funding account cannot receive two settlements for one match.');
            }
            $subjects[$subject] = true;
            $banks += (int) $entry->house;
            $participants[$entry->participationId] = true;
            if ($entry->reservationId !== null) {
                $reserves[$entry->reservationId] = true;
            }
            $initial = $initial->plus($entry->initial);
            $returned = $returned->plus($entry->returned);
        }
        $requiresBank = $this->match->profile === 'blackjack' && $this->mode !== TableMode::ScoreOnly;
        if ($banks !== (int) $requiresBank) {
            throw new InvalidArgumentException('Only a funded Blackjack match requires one house balance.');
        }
        if ($this->mode !== TableMode::ScoreOnly && count($this->entries) === $banks) {
            throw new InvalidArgumentException('A chip settlement requires at least one participant.');
        }
        if ($initial->units !== $returned->units) {
            throw new InvalidArgumentException('Final player and house returns must conserve every contributed unit.');
        }
    }

    public function fingerprint(): string
    {
        return hash('sha256', json_encode($this->toArray(), JSON_THROW_ON_ERROR));
    }

    public function toArray(): array
    {
        return ['match' => $this->match->toArray(), 'mode' => $this->mode->value, 'outcome' => $this->outcome,
            'completed_at' => $this->completedAt,
            'entries' => array_map(static fn (SettlementEntry $entry): array => $entry->toArray(), $this->entries),
            'scores' => array_map(static fn (ParticipantScore $score): array => $score->toArray(), $this->scores)];
    }
}
