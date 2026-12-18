<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\TwentyOne;

use P5ych0\CardGames\Games\Common\Seats;
use P5ych0\CardGames\Games\Common\State;
use P5ych0\CardGames\Support\Validate;

final class BankingRecord
{
    public static function validate(TwentyOneGame $game, array $record, bool $dealt, bool $settled): void
    {
        $state = $game->state;
        $ids = Seats::ids($game->setup);
        State::require($state['blackjack'] ? $record['banker'] === '' : in_array($record['banker'], $ids, true));
        Validate::keys($record['hands'], $ids);
        $cards = $record['dealer'];
        State::require(is_array($cards) && array_is_list($cards));
        $occupied = [];
        foreach ($record['hands'] as $id => $hands) {
            State::require(is_array($hands) && array_is_list($hands) && count($hands) <= ($game->setup->options['max-split-hands'] ?? 1));
            State::require($id !== $record['banker'] || $hands === []);
            foreach ($hands as $hand) {
                self::hand($game, $id, $hand, $occupied, $dealt);
                $cards = [...$cards, ...$hand['cards']];
            }
        }
        $copies = $game->setup->options['decks'] ?? 1;
        foreach ($cards as $card) {
            State::require(is_string($card) && preg_match($state['blackjack'] ? '/\A[SHDC][2-9+JQKA]\z/' : '/\A[SHDC][6-9+JQKA]\z/', $card) === 1);
        }
        State::require($cards === [] || max(array_count_values($cards)) <= $copies);
        foreach ($record['insurance'] as $id => $insurance) {
            State::require($state['blackjack'] && $game->setup->options['insurance'] && is_array($insurance) && isset($record['hands'][$id][0]));
            State::shape($insurance, ['bet' => 0]);
            State::integer($insurance['bet'], 1, $game->setup->options['max-bet']);
        }
        BankingValidation::hands($record, $state['blackjack'], $game->setup->options, $dealt, $settled);
        (new BankCoverage($game->setup, $state['blackjack']))->validateRecord($record);
    }
    private static function hand(TwentyOneGame $game, string $id, mixed $hand, array &$occupied, bool $dealt): void
    {
        State::require(is_array($hand));
        State::shape($hand, ['zone' => '', 'bet' => 0, 'cover' => 0, 'split' => false, 'aces' => false, 'doubled' => false, 'status' => '', 'cards' => []]);
        $allowed = [];
        for ($i = 0; $i < ($game->setup->options['max-split-hands'] ?? 1); ++$i) {
            $allowed[] = Seats::hand($id) . '-' . $i;
        }
        State::require(in_array($hand['zone'], $allowed, true) && !in_array($hand['zone'], $occupied, true));
        $occupied[] = $hand['zone'];
        State::integer($hand['bet'], 2 * $game->setup->options['min-bet'], 4 * $game->setup->options['max-bet']);
        State::integer($hand['cover'], $hand['bet'], intdiv(3 * $hand['bet'], 2));
        BankingValidation::baseStake($hand, $game->setup->options);
        State::require($hand['bet'] % 2 === 0 && in_array($hand['status'], ['ready', 'stand', 'bust', 'surrender'], true));
        State::require(!$hand['aces'] || $hand['split']);
        State::require($game->state['blackjack'] || (!$hand['split'] && !$hand['aces'] && !$hand['doubled'] && $hand['status'] !== 'surrender'));
        State::require(array_is_list($hand['cards']) && ($dealt ? count($hand['cards']) >= ($game->state['blackjack'] ? 2 : 1) : $hand['cards'] === []));
    }
}
