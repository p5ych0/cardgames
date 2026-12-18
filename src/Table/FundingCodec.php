<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Table;

use P5ych0\CardGames\Game\ScoreValue;
use P5ych0\CardGames\Support\Validate;

final readonly class FundingCodec
{
    public function amount(array $value): FundingAmount
    {
        Validate::keys($value, ['asset', 'units']);

        return new FundingAmount($value['asset'], $value['units']);
    }

    public function context(array $value): MatchContext
    {
        Validate::keys($value, ['table_id', 'match_id', 'session_id', 'profile', 'started_at']);

        return new MatchContext($value['table_id'], $value['match_id'], $value['session_id'], $value['profile'], $value['started_at']);
    }

    public function reservation(?array $value): ?PlayReservation
    {
        if ($value === null) {
            return null;
        }
        Validate::keys($value, ['request', 'match_id']);
        $request = $value['request'];
        Validate::keys($request, ['id', 'player_id', 'table_id', 'participation_id', 'seat_id', 'amount', 'expires_at']);

        return new PlayReservation(new ReservationRequest($request['id'], $request['player_id'], $request['table_id'],
            $request['participation_id'], $request['seat_id'], $this->amount($request['amount']), $request['expires_at']), $value['match_id']);
    }

    public function entry(array $value): SettlementEntry
    {
        Validate::keys($value, ['player_id', 'participation_id', 'seat_id', 'initial', 'returned', 'reservation_id', 'house']);

        return new SettlementEntry($value['player_id'], $value['participation_id'], $value['seat_id'],
            $this->amount($value['initial']), $this->amount($value['returned']), $value['reservation_id'], $value['house']);
    }

    public function score(array $value): ParticipantScore
    {
        Validate::keys($value, ['player_id', 'scope', 'components']);
        $components = [];
        foreach ($value['components'] as $name => $fraction) {
            Validate::keys($fraction, ['numerator', 'denominator']);
            $components[$name] = new ScoreValue($fraction['numerator'], $fraction['denominator']);
        }

        return new ParticipantScore($value['player_id'], $value['scope'], $components);
    }

    public function plan(array $value): SettlementPlan
    {
        Validate::keys($value, ['match', 'mode', 'outcome', 'completed_at', 'entries', 'scores']);

        return new SettlementPlan($this->context($value['match']), TableMode::from($value['mode']), $value['outcome'], $value['completed_at'],
            array_map($this->entry(...), $value['entries']), array_map($this->score(...), $value['scores']));
    }
}
