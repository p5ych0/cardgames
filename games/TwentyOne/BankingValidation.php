<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\TwentyOne;

use P5ych0\CardGames\Games\Common\Cards;
use P5ych0\CardGames\Games\Common\State;

final class BankingValidation
{
    public static function hands(array $record, bool $blackjack, array $options, bool $dealt, bool $settled): void
    {
        $betters = 0;
        $needsDealer = false;
        foreach ($record['hands'] as $id => $hands) {
            $betters += (int) ($hands !== []);
            $playerNeedsDealer = self::player($record, $id, $blackjack, $options, $dealt, $settled);
            $needsDealer = $needsDealer || $playerNeedsDealer;
        }
        if (!$dealt || $betters === 0) {
            State::require($record['dealer'] === []);

            return;
        }
        State::require(count($record['dealer']) >= ($blackjack ? 2 : 1));
        if ($blackjack) {
            for ($length = 2; $length < count($record['dealer']); ++$length) {
                State::require($settled && $needsDealer && self::dealerHits(array_slice($record['dealer'], 0, $length), $options));
            }
            State::require(!$settled || !$needsDealer || !self::dealerHits($record['dealer'], $options));
        }
    }

    public static function baseStake(array $hand, array $options): int
    {
        $divisor = $hand['doubled'] ? 2 : 1;
        State::require($hand['bet'] % $divisor === 0);
        $base = intdiv($hand['bet'], $divisor);
        State::require($base % 2 === 0);
        State::integer($base, 2 * $options['min-bet'], 2 * $options['max-bet']);

        return $base;
    }

    private static function player(
        array $record,
        string $id,
        bool $blackjack,
        array $options,
        bool $dealt,
        bool $settled,
    ): bool {
        $hands = $record['hands'][$id];
        $needsDealer = false;
        $base = null;
        $firstRanks = [];
        foreach ($hands as $hand) {
            $stake = self::baseStake($hand, $options);
            State::require($base === null || $stake === $base);
            $base = $stake;
            $original = str_ends_with($hand['zone'], '-0');
            $cover = ($blackjack && $original ? intdiv(3 * $stake, 2) : $stake) + ($hand['doubled'] ? $stake : 0);
            State::require($hand['cover'] === $cover);
            State::require($hand['split'] === (count($hands) > 1));
            State::require(!$hand['doubled'] || !$hand['split'] || $options['double-after-split']);
            if (!$dealt) {
                State::require($hand['status'] === 'ready' && !$hand['split'] && !$hand['doubled']);
                continue;
            }
            $value = self::playedHand($record, $hand, $blackjack, $options, $settled);
            $firstRanks[] = Cards::rank($hand['cards'][0]);
            $needsDealer = $needsDealer || (!$value['bust'] && !$value['natural'] && $hand['status'] !== 'surrender');
        }
        if (count($firstRanks) > 1) {
            State::require(count(array_unique($firstRanks)) === 1 || ($options['split-tens'] && min($firstRanks) >= 10 && max($firstRanks) <= 13));
        }
        if (isset($record['insurance'][$id])) {
            State::require($blackjack && $options['insurance'] && $base !== null && $record['insurance'][$id]['bet'] === intdiv($base, 2)
                && isset($record['dealer'][0]) && Cards::rank($record['dealer'][0]) === 14);
        }
        return $needsDealer;
    }

    private static function playedHand(
        array $record,
        array $hand,
        bool $blackjack,
        array $options,
        bool $settled,
    ): array {
        $value = HandValue::of($hand['cards'], $blackjack, $options, $hand['split']);
        State::require(!$hand['split'] || $hand['aces'] === (Cards::rank($hand['cards'][0]) === 14));
        State::require(($hand['status'] === 'bust') === $value['bust']);
        State::require(!$hand['doubled'] || count($hand['cards']) === 3);
        State::require(!$hand['aces'] || (count($hand['cards']) === 2 && Cards::rank($hand['cards'][0]) === 14));
        if ($hand['status'] === 'ready') {
            State::require(!$settled && !$value['bust'] && !$value['golden'] && $value['total'] < 21 && !$hand['aces'] && !$hand['doubled']);
        }
        if ($hand['status'] === 'surrender') {
            State::require($blackjack && $options['surrender'] && !$hand['split'] && !$hand['doubled'] && count($hand['cards']) === 2
                && !HandValue::of($record['dealer'], true, $options)['natural']);
        }
        return $value;
    }

    private static function dealerHits(array $cards, array $options): bool
    {
        $value = HandValue::of($cards, true, $options);

        return $value['total'] < 17 || ($value['total'] === 17 && $value['soft'] && $options['hit-soft-17']);
    }
}
