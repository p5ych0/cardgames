<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Table;

use InvalidArgumentException;
use P5ych0\CardGames\Game\GameRegistry;
use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Game\InitialStacks;
use P5ych0\CardGames\Runtime\TableRegistryFactory;

final readonly class TableRules
{
    public function __construct(
        private TableRegistryFactory $registries,
        private array $chipProfiles = ['holdem', 'blackjack', 'ochko'],
    ) {
    }

    public function normalize(TableConfig $config): TableConfig
    {
        $chipGame = in_array($config->profile, $this->chipProfiles, true);
        $chipAccounting = $config->funding->mode !== TableMode::ScoreOnly;
        if ($config->funding->stackPolicy === 'individual_buy_in' && $config->profile !== 'holdem') {
            throw new InvalidArgumentException('Individual buy-ins require the Holdem profile.');
        }
        if ($chipGame !== $chipAccounting) {
            throw new InvalidArgumentException('The table accounting mode does not match the game profile.');
        }
        $options = $this->options($config, $chipGame);
        $registry = $this->registry($config);
        [$counts, $normalized, $warnings] = $this->rosters($registry, $config, $options);
        if ($config->profile === 'durak') {
            unset($normalized['transfer-first']);
        }
        if ($config->profile === 'holdem' && $normalized['ante'] >= $config->funding->buyIn) {
            $warnings[] = 'The ante exhausts the initial stack and may cause automatic all-in settlement.';
        }

        return $config->normalized($counts, $normalized, $warnings);
    }

    private function options(TableConfig $config, bool $chipGame): array
    {
        $options = $config->options;
        if ($config->profile === 'durak' && array_key_exists('transfer-first', $options)) {
            throw new InvalidArgumentException('options.transfer-first belongs only to durak-transfer tables.');
        }
        if ($chipGame) {
            $individual = $config->funding->stackPolicy === 'individual_buy_in';
            if ($individual && array_key_exists('stack', $options)) {
                throw new InvalidArgumentException('Individual buy-ins cannot also specify options.stack.');
            }
            if (array_key_exists('stack', $options) && $options['stack'] !== $config->funding->buyIn) {
                throw new InvalidArgumentException('options.stack conflicts with the fixed table buy-in.');
            }
            if (!$individual) {
                $options['stack'] = $config->funding->buyIn;
            }
        }
        foreach ($this->registries->required($config->profile, $config->protectedPlay()) as $key => $value) {
            if (array_key_exists($key, $options) && $options[$key] !== $value) {
                throw new InvalidArgumentException('Required dealing policy conflicts at options.' . $key);
            }
            $options[$key] = $value;
        }

        return $options;
    }

    private function rosters(GameRegistry $registry, TableConfig $config, array $options): array
    {
        $counts = [];
        $normalized = [];
        $problems = [];
        foreach ($config->allowedPlayers as $count) {
            try {
                $stacks = $this->allocation($config, $count);
                $setup = $registry->validateSetup($config->profile, GameSetup::numbered($count, $options, $stacks));
                $counts[] = $count;
                $normalized = $setup->options;
            } catch (InvalidArgumentException $error) {
                if (count($config->allowedPlayers) === 1) {
                    throw $error;
                }
                $problems[] = $count . ' players: ' . $error->getMessage();
            }
        }
        if ($counts === []) {
            throw new InvalidArgumentException('No permitted starting roster: ' . implode(' ', $problems));
        }
        sort($counts);

        return [$counts, $normalized, []];
    }

    public function registry(TableConfig $config): GameRegistry
    {
        return $this->registries->create($config->profile, $config->allowedShuffles, $config->competitive,
            $config->funding->mode === TableMode::ProfileReserved);
    }

    private function allocation(TableConfig $config, int $count): ?InitialStacks
    {
        if ($config->funding->stackPolicy !== 'individual_buy_in') {
            return null;
        }
        $ids = array_map(static fn (int $number): string => 'p' . $number, range(1, $count));
        // The entire admitted range must fit the model's conserved supply.
        new InitialStacks(array_fill_keys($ids, $config->funding->maximumBuyIn));

        return new InitialStacks(array_fill_keys($ids, $config->funding->buyIn));
    }
}
