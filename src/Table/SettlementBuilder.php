<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Table;

use DomainException;
use P5ych0\CardGames\Game\ChipBalance;
use P5ych0\CardGames\Game\ChipUnit;
use P5ych0\CardGames\Game\GameSettlement;

final readonly class SettlementBuilder
{
    public function completed(Table $table, int $completedAt): SettlementPlan
    {
        $match = $table->match() ?? throw new DomainException('No active match.');

        return $this->plan($table, $match->settlement(), $completedAt);
    }

    public function cancelled(Table $table, int $completedAt): SettlementPlan
    {
        $match = $table->match() ?? throw new DomainException('No active match.');
        if ($match->gameplayStarted() || $match->view(null)->status->isTerminal()) {
            throw new DomainException('Only a nonterminal match before gameplay can refund its original contributions.');
        }
        $balances = [];
        $house = null;
        if ($match->config->funding->mode !== TableMode::ScoreOnly) {
            foreach ($match->roster->seats as $seat) {
                $balances[$match->roster->local($seat->playerId)] = new ChipBalance($seat->buyIn, $seat->buyIn);
            }
            if ($match->config->profile === 'blackjack') {
                $house = new ChipBalance($match->config->options['bank'], $match->config->options['bank']);
            }
        }

        return $this->plan($table, new GameSettlement('cancelled', $balances, $house), $completedAt);
    }

    private function plan(Table $table, GameSettlement $result, int $completedAt): SettlementPlan
    {
        $match = $table->match();
        $entries = [];
        if ($match->config->funding->mode !== TableMode::ScoreOnly) {
            if (array_keys($result->players) !== array_keys($match->roster->mapping())) {
                throw new DomainException('Financial games must return a final balance for every participant.');
            }
            foreach ($result->players as $local => $balance) {
                $entries[] = $this->player($match->roster->seat($local), $balance, $result->unit);
            }
            $entries = [...$entries, ...$this->house($table, $result)];
        } elseif ($result->players !== [] || $result->house !== null) {
            throw new DomainException('Score-only games cannot submit chip settlements.');
        }
        $scores = [];
        foreach ($result->scores as $score) {
            if (isset($match->roster->mapping()[$score->subject])) {
                $scores[] = new ParticipantScore($match->roster->seat($score->subject)->playerId, $score->scope, $score->components);
            }
        }

        return new SettlementPlan($match->context, $match->config->funding->mode, $result->outcome, $completedAt, $entries, $scores);
    }

    private function player(Seat $seat, ChipBalance $balance, ChipUnit $unit): SettlementEntry
    {
        $initial = $this->amount($balance->initial, $unit);
        if ($initial->units !== FundingAmount::wholeChips($seat->buyIn)->units) {
            throw new DomainException('The game changed a participant contribution.');
        }

        return new SettlementEntry($seat->playerId, $seat->participationId, (string) $seat->number, $initial,
            $this->amount($balance->remaining, $unit), $seat->reservation?->request->id);
    }

    private function house(Table $table, GameSettlement $result): array
    {
        $match = $table->match();
        if ($match->config->profile !== 'blackjack') {
            if ($result->house !== null) {
                throw new DomainException('This table has no registered house-bank funding policy.');
            }

            return [];
        }
        $balance = $result->house ?? throw new DomainException('The blackjack house balance is required.');
        $initial = $this->amount($balance->initial, $result->unit);
        if ($initial->units !== FundingAmount::wholeChips($match->config->options['bank'])->units) {
            throw new DomainException('The game changed the initial house bank.');
        }
        $reserve = $match->houseReservation;

        return [new SettlementEntry(HouseAccount::forOwner($table->ownerId), $reserve?->request->participationId ?? 'house-' . hash('sha256', $match->context->matchId),
            'house', $initial, $this->amount($balance->remaining, $result->unit), $reserve?->request->id, true)];
    }

    private function amount(int $amount, ChipUnit $unit): FundingAmount
    {
        return $unit === ChipUnit::Whole ? FundingAmount::wholeChips($amount) : new FundingAmount('CHIP', $amount);
    }
}
