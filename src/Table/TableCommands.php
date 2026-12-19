<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Table;

use DomainException;

final readonly class TableCommands
{
    public function __construct(private TableSeating $seating, private TableLifecycle $lifecycle, private TableAccess $access)
    {
    }

    public function execute(Table $table, TableActor $actor, TableCommand $command): void
    {
        $args = $command->arguments;
        match ($command->operation) {
            TableOperation::Join => $this->seating->join($table, $actor, $args['seat'], $args['invite'], $args['buy_in']),
            TableOperation::Leave => $this->seating->leave($table, $actor),
            TableOperation::Ready => $this->seating->ready($table, $actor, true),
            TableOperation::Unready => $this->seating->ready($table, $actor, false),
            TableOperation::Start => $this->lifecycle->start($table, $actor),
            TableOperation::Act => $this->lifecycle->act($table, $actor, $args['session_id'], $args['session_revision'], $args['action'], $args['arguments']),
            TableOperation::ReadyNext => $this->readyNext($table, $actor, $args),
            TableOperation::Disconnect => $this->seating->disconnect($table, $actor),
            TableOperation::Reconnect => $this->reconnect($table, $actor),
            TableOperation::Expire, TableOperation::Settle => $this->system($table, $actor, $command->operation),
            TableOperation::Cancel, TableOperation::Close, TableOperation::Revoke => $this->owner($table, $actor, $command),
        };
    }

    private function reconnect(Table $table, TableActor $actor): void
    {
        if ($table->seat($actor->playerId) === null) {
            throw new DomainException('Only a verified seat owner may reconnect.');
        }
        // Apply a due model timeout before clearing the disconnect deadline.
        $this->lifecycle->expire($table);
        $this->seating->reconnect($table, $actor);
    }

    private function readyNext(Table $table, TableActor $actor, array $args): void
    {
        $seat = $table->seat($actor->playerId) ?? throw new DomainException('No seat belongs to this participant.');
        $seat->requireController($actor);
        if ($table->status() !== TableStatus::Running || $table->match()?->context->sessionId !== $args['session_id']) {
            throw new DomainException('The round confirmation targets another or inactive match.');
        }
        $table->match()->readyForNext($seat->playerId, $args['round']);
    }

    private function system(Table $table, TableActor $actor, TableOperation $operation): void
    {
        if (!$actor->isSystem()) {
            throw new DomainException('Only a trusted system context can run expiry and settlement.');
        }
        match ($operation) {
            TableOperation::Expire => $this->expire($table),
            TableOperation::Settle => $this->lifecycle->settle($table),
            default => throw new DomainException('Unknown system operation.'),
        };
    }

    private function expire(Table $table): void
    {
        $this->seating->expire($table);
        $this->lifecycle->expire($table);
    }

    private function owner(Table $table, TableActor $actor, TableCommand $command): void
    {
        $this->access->requireOwner($table, $actor);
        match ($command->operation) {
            TableOperation::Cancel => $this->lifecycle->cancel($table),
            TableOperation::Close => $this->seating->close($table),
            TableOperation::Revoke => $table->revoke($command->arguments['invitation_id']),
            default => throw new DomainException('Unknown owner operation.'),
        };
    }
}
