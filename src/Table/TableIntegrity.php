<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Table;

use InvalidArgumentException;

final readonly class TableIntegrity
{
    public function require(Table $table): void
    {
        $match = $table->match();
        $funded = $table->config()->funding->mode === TableMode::ProfileReserved;
        foreach ($table->seats() as $seat) {
            if ((!$funded && $seat->reservation !== null) || ($funded && $match !== null && $seat->reservation === null)
                || ($seat->ready && $seat->consent !== $table->config()->fingerprint())
            ) {
                throw new InvalidArgumentException('Seat funding or consent disagrees with table terms.');
            }
            if ($match !== null) {
                $frozen = $match->roster->seat($match->roster->local($seat->playerId));
                if ($frozen->number !== $seat->number || $frozen->participationId !== $seat->participationId || $frozen->buyIn !== $seat->buyIn
                    || $frozen->reservation?->request->toArray() !== $seat->reservation?->request->toArray()
                ) {
                    throw new InvalidArgumentException('The active roster cannot change during a match.');
                }
            }
            if ($seat->reservation !== null && $seat->reservation->matchId !== $match?->context->matchId) {
                throw new InvalidArgumentException('Reservation lifecycle differs from table lifecycle.');
            }
        }
        if ($match !== null && count($match->roster->seats) !== count($table->seats())) {
            throw new InvalidArgumentException('Missing active match participant.');
        }
        $this->history($table);
        $this->funding($table);
        $this->pending($table);
    }

    private function history(Table $table): void
    {
        $ids = [];
        $plans = [...$table->history(), ...($table->settlement() === null ? [] : [$table->settlement()])];
        foreach ($plans as $plan) {
            if ($plan->match->tableId !== $table->id || isset($ids[$plan->match->matchId])) {
                throw new InvalidArgumentException('Duplicate settlement or another table in match history.');
            }
            foreach ($plan->entries as $entry) {
                if ($entry->house && $entry->playerId !== HouseAccount::forOwner($table->ownerId)) {
                    throw new InvalidArgumentException('The recorded bank belongs to another table owner.');
                }
            }
            $ids[$plan->match->matchId] = true;
        }
        if ($table->settlement() !== null && $table->settlement()->match->toArray() !== $table->match()?->context->toArray()) {
            throw new InvalidArgumentException('Pending settlement belongs to another match.');
        }
    }

    private function funding(Table $table): void
    {
        $match = $table->match();
        if ($match === null) {
            return;
        }
        $house = $match->houseReservation;
        $requiresHouse = $match->config->funding->mode === TableMode::ProfileReserved && $match->config->profile === 'blackjack';
        if ($requiresHouse !== ($house !== null)) {
            throw new InvalidArgumentException('Unexpected or missing full house-bank reservation.');
        }
        if ($house !== null && ($house->matchId !== $match->context->matchId || $house->request->playerId !== HouseAccount::forOwner($table->ownerId)
            || $house->request->tableId !== $table->id || $house->request->seatId !== 'house'
            || $house->request->amount->units !== FundingAmount::wholeChips($match->config->options['bank'])->units)
        ) {
            throw new InvalidArgumentException('The house reservation does not match this game.');
        }
    }

    private function pending(Table $table): void
    {
        $match = $table->match();
        $plan = $table->settlement();
        if ($match === null) {
            return;
        }
        $terminal = $match->view(null)->status->isTerminal();
        if ($terminal && $plan === null) {
            throw new InvalidArgumentException('A terminal game requires a durable pending settlement.');
        }
        if ($plan !== null) {
            $builder = new SettlementBuilder();
            $expected = $terminal ? $builder->completed($table, $plan->completedAt) : $builder->cancelled($table, $plan->completedAt);
            if ($expected->toArray() !== $plan->toArray()) {
                throw new InvalidArgumentException('Pending payouts differ from the engine-computed result.');
            }
        }
    }
}
