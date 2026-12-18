<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\Common;

use P5ych0\CardGames\Components\Dealer;
use P5ych0\CardGames\Game\ActionDefinition;
use P5ych0\CardGames\Game\GameStatus;
use P5ych0\CardGames\Game\GameView;
use P5ych0\CardGames\Game\Viewer;
use P5ych0\CardGames\Input\Field;
use P5ych0\CardGames\Input\InputSchema;
use P5ych0\CardGames\Input\InputType;

final readonly class DealFlow
{
    public function __construct(private CardGame $game)
    {
    }

    public function prepare(string $seat, ?string $cutter, int $minimum = 1, ?string $automatic = null): bool
    {
        $game = $this->game;
        $game->table->collect();
        $game->dealer->begin($seat, $cutter, $minimum, count($game->table->deck->stock()) - $minimum);
        if ($automatic !== null) {
            $game->dealer->shuffle($game->table->deck, $game->services->random, $seat, $automatic);
        }

        return $this->advance();
    }

    public function pending(): bool
    {
        $game = $this->game;
        return in_array($game->state['phase'], ['shuffle', 'cut', 'deal'], true);
    }

    public function act(string $actor, string $action, array $arguments): bool
    {
        $game = $this->game;
        match ($action) {
            'shuffle' => $game->dealer->shuffle($game->table->deck, $game->services->random, $actor, $arguments['type']),
            'keep-shuffle' => $game->dealer->shuffle($game->table->deck, $game->services->random, $actor, $game->dealer->previousChoice($actor)),
            'cut' => $game->dealer->cut($game->table->deck, $actor, $arguments['count']),
            'deal' => $game->dealer->complete($actor),
        };

        return $this->advance();
    }

    private function advance(): bool
    {
        $game = $this->game;
        $round = $game->dealer->current();
        if ($round['seat'] === Dealer::HOUSE && $round['phase'] === 'deal') {
            $game->dealer->complete(Dealer::HOUSE);
            $round = $game->dealer->current();
        }
        if ($round['phase'] === 'dealt') {
            return true;
        }
        $game->state['phase'] = $round['phase'];
        $game->state['actor'] = $round['phase'] === 'cut' ? $round['cutter'] : $round['seat'];

        return false;
    }

    public function view(Viewer $viewer, string $title): GameView
    {
        $game = $this->game;
        if ($viewer->playerId !== null) {
            $game->setup->player($viewer->playerId);
        }
        $round = $game->dealer->current();
        $choice = $round['shuffle'] ?: $game->dealer->previousChoice($round['seat']);
        $label = $choice === '' ? 'Choose a shuffle before your first deal.' : $game->dealer->shufflers->choices()[$choice];
        $dealerName = $round['seat'] === Dealer::HOUSE ? 'automatic dealer' : $round['seat'];
        $lines = ['Hand: ' . $game->state['hand'], 'Dealer: ' . $dealerName, 'To act: ' . $game->state['actor'],
            'Shuffle: ' . $label, 'Cutter: ' . ($round['cutter'] ?? 'not required by this profile')];

        return new GameView(
            $title,
            $round['phase'],
            GameStatus::Active,
            $lines,
            $viewer->playerId === $game->state['actor'] ? $this->actions() : []
        );
    }

    public function actions(): array
    {
        $game = $this->game;
        $round = $game->dealer->current();
        if ($round['phase'] === 'cut') {
            return [new ActionDefinition('cut', 'Cut the shuffled pack', new InputSchema(
                new Field(
                    'count',
                    'Top cards to move below the pack',
                    InputType::Integer,
                    minimum: $round['minimum'],
                    maximum: $round['maximum']
                ),
            ))];
        }
        if ($round['phase'] === 'deal') {
            return [new ActionDefinition('deal', 'Deal the cards')];
        }
        $actions = [new ActionDefinition('shuffle', 'Choose a shuffle', new InputSchema(
            new Field('type', 'Shuffle type', InputType::Choice, choices: $game->dealer->shufflers->choices()),
        ))];
        if ($game->dealer->previousChoice($round['seat']) !== '') {
            array_unshift($actions, new ActionDefinition('keep-shuffle', 'Keep my previous shuffle'));
        }

        return $actions;
    }

    public static function previousSeat(array $ids, string $seat): string
    {
        $index = array_search($seat, $ids, true);
        State::require($index !== false);

        return $ids[($index + count($ids) - 1) % count($ids)];
    }

    public function validate(string $seat, ?string $cutter, int $minimum = 1, ?string $automatic = null, ?int $preparations = null): void
    {
        $game = $this->game;
        $rounds = $game->dealer->snapshot()['rounds'];
        State::require(count($rounds) === ($preparations ?? $game->state['hand']));
        $round = $game->dealer->current();
        self::requirePolicy($round, $seat, $cutter, $minimum, count($game->table->snapshot()['deck']['physical_ids']) - $minimum, $automatic);
        if ($this->pending()) {
            State::require($round['phase'] === $game->state['phase']);
            State::require($game->state['actor'] === ($round['phase'] === 'cut' ? $cutter : $seat));
            foreach ($game->table->snapshot()['zones'] as $cards) {
                State::require($cards === []);
            }
            State::require($game->table->deck->discarded() === []);
        } else {
            State::require($round['phase'] === 'dealt');
        }
    }
    public static function requirePolicy(array $round, string $seat, ?string $cutter, int $minimum, int $maximum, ?string $automatic = null): void
    {
        State::require($round['seat'] === $seat && $round['cutter'] === $cutter && $round['minimum'] === $minimum);
        State::require($round['maximum'] === $maximum && ($automatic === null || $round['shuffle'] === $automatic));
    }

}
