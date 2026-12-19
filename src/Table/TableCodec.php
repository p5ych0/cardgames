<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Table;

use InvalidArgumentException;
use P5ych0\CardGames\Support\Validate;

final readonly class TableCodec
{
    public function __construct(private TableRules $rules, private FundingCodec $funding = new FundingCodec())
    {
    }

    public function config(array $value): TableConfig
    {
        Validate::keys($value, ['profile', 'allowed_players', 'funding', 'options', 'visibility', 'start_policy',
            'allowed_shuffles', 'competitive', 'disconnect_seconds', 'reservation_seconds', 'entry_requirements', 'warnings']);
        $funding = $value['funding'];
        Validate::keys($funding, ['mode', 'buy_in', 'stack_policy', 'maximum_buy_in']);

        return new TableConfig($value['profile'], $value['allowed_players'],
            new FundingTerms(TableMode::from($funding['mode']), $funding['buy_in'], $funding['stack_policy'], $funding['maximum_buy_in']), $value['options'],
            TableVisibility::from($value['visibility']), StartPolicy::from($value['start_policy']), $value['allowed_shuffles'],
            $value['competitive'], $value['disconnect_seconds'], $value['reservation_seconds'], $value['entry_requirements'], $value['warnings']);
    }

    public function seat(array $value): Seat
    {
        Validate::keys($value, ['number', 'player_id', 'display_name', 'controller_id', 'participation_id', 'buy_in',
            'reservation', 'ready', 'consent', 'disconnected_until', 'leave_after', 'confirmation_until']);

        return new Seat($value['number'], $value['player_id'], $value['display_name'], $value['controller_id'],
            $value['participation_id'], $value['buy_in'], $this->funding->reservation($value['reservation']),
            $value['ready'], $value['consent'], $value['disconnected_until'], $value['leave_after'], $value['confirmation_until']);
    }

    public function match(array $value): TableMatch
    {
        Validate::keys($value, ['context', 'config', 'seats', 'session', 'ready_next', 'house_reservation', 'timeouts']);
        $config = $this->config($value['config']);
        if ($this->rules->normalize($config)->toArray() !== $config->toArray()) {
            throw new InvalidArgumentException('A match requires normalized frozen configuration.');
        }
        $session = $this->rules->registry($config)->restore($value['session']);
        $setup = $this->rules->registry($config)->validateSetup($config->profile,
            (new MatchRoster(array_map($this->seat(...), $value['seats'])))->setup($config));
        if ($setup->toArray() !== $session->setup->toArray()) {
            throw new InvalidArgumentException('Saved session options differ from the frozen table terms.');
        }

        return new TableMatch($this->funding->context($value['context']), $config, new MatchRoster(array_map($this->seat(...), $value['seats'])),
            $session, $this->funding->reservation($value['house_reservation']), $value['ready_next'], $value['timeouts']);
    }

    public function invitation(array $value): TableInvitation
    {
        Validate::keys($value, ['id', 'player_id', 'digest', 'expires_at']);

        return new TableInvitation($value['id'], $value['player_id'], $value['digest'], $value['expires_at']);
    }

    public function decode(array $value): Table
    {
        Validate::keys($value, ['id', 'owner_id', 'config', 'revision', 'status', 'seats', 'match', 'invitations', 'draining', 'settlement', 'history']);
        $config = $this->config($value['config']);
        if ($this->rules->normalize($config)->toArray() !== $config->toArray()) {
            throw new InvalidArgumentException('Saved table terms are not normalized.');
        }
        $invitations = [];
        foreach ($value['invitations'] as $saved) {
            $invite = $this->invitation($saved);
            if (isset($invitations[$invite->id])) {
                throw new InvalidArgumentException('Duplicate table invitation.');
            }
            $invitations[$invite->id] = $invite;
        }
        $table = new Table($value['id'], $value['owner_id'], $config, $value['revision'], TableStatus::from($value['status']),
            array_map($this->seat(...), $value['seats']), $value['match'] === null ? null : $this->match($value['match']), $invitations,
            $value['draining'], $value['settlement'] === null ? null : $this->funding->plan($value['settlement']),
            array_map($this->funding->plan(...), $value['history']));
        (new TableIntegrity())->require($table);

        return $table;
    }
}
