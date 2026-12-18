<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Table;

use InvalidArgumentException;
use P5ych0\CardGames\Support\ScalarData;
use P5ych0\CardGames\Support\Validate;

final readonly class TableConfig
{
    public array $allowedPlayers;
    public array $options;
    public array $allowedShuffles;
    public array $entryRequirements;
    public array $warnings;

    public function __construct(
        public string $profile,
        array $allowedPlayers,
        public FundingTerms $funding,
        array $options = [],
        public TableVisibility $visibility = TableVisibility::Public,
        public StartPolicy $startPolicy = StartPolicy::Owner,
        array $allowedShuffles = ['uniform'],
        public bool $competitive = false,
        public int $disconnectSeconds = 120,
        public int $reservationSeconds = 600,
        array $entryRequirements = [],
        array $warnings = [],
    ) {
        $this->allowedPlayers = ScalarData::copy($allowedPlayers);
        $this->options = ScalarData::copy($options);
        $this->allowedShuffles = ScalarData::copy($allowedShuffles);
        $this->entryRequirements = ScalarData::copy($entryRequirements);
        $this->warnings = ScalarData::copy($warnings);
        $this->validate();
    }

    private function validate(): void
    {
        Validate::id($this->profile);
        $allowedPlayers = $this->allowedPlayers;
        $allowedShuffles = $this->allowedShuffles;
        if ($allowedPlayers === [] || !array_is_list($allowedPlayers)
            || count(array_unique($allowedPlayers, SORT_REGULAR)) !== count($allowedPlayers)
            || array_filter($allowedPlayers, static fn (mixed $count): bool => !is_int($count) || $count < 1 || $count > 1000) !== []
        ) {
            throw new InvalidArgumentException('A table requires a nonempty set of distinct positive roster sizes.');
        }
        Validate::ids($allowedShuffles);
        if ($allowedShuffles === [] || $this->disconnectSeconds < 1 || $this->disconnectSeconds > 86400
            || $this->reservationSeconds < 1 || $this->reservationSeconds > 86400
        ) {
            throw new InvalidArgumentException('Invalid shuffle choices or table timeouts.');
        }
        if ($this->protectedPlay() && $allowedShuffles !== ['uniform']) {
            throw new InvalidArgumentException('Competitive or profile-reserved tables require uniform shuffle only.');
        }
    }

    public function protectedPlay(): bool
    {
        return $this->competitive || $this->funding->mode === TableMode::ProfileReserved;
    }

    public function capacity(): int
    {
        return max($this->allowedPlayers);
    }

    public function normalized(array $allowedPlayers, array $options, array $warnings): self
    {
        return new self($this->profile, $allowedPlayers, $this->funding, $options, $this->visibility, $this->startPolicy,
            $this->allowedShuffles, $this->competitive, $this->disconnectSeconds, $this->reservationSeconds, $this->entryRequirements, $warnings);
    }

    public function fingerprint(): string
    {
        return hash('sha256', json_encode($this->toArray(), JSON_THROW_ON_ERROR));
    }

    public function toArray(): array
    {
        return ['profile' => $this->profile, 'allowed_players' => $this->allowedPlayers, 'funding' => $this->funding->toArray(),
            'options' => $this->options, 'visibility' => $this->visibility->value, 'start_policy' => $this->startPolicy->value,
            'allowed_shuffles' => $this->allowedShuffles, 'competitive' => $this->competitive,
            'disconnect_seconds' => $this->disconnectSeconds, 'reservation_seconds' => $this->reservationSeconds,
            'entry_requirements' => $this->entryRequirements, 'warnings' => $this->warnings];
    }
}
