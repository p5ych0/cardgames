<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Games\Preferans;

use P5ych0\CardDeck\Shufflers\ShuffleStrategy;
use P5ych0\CardGames\Game\GameCommand;
use P5ych0\CardGames\Game\GameRegistry;
use P5ych0\CardGames\Game\Session;
use P5ych0\CardGames\Game\Viewer;
use P5ych0\CardGames\Games\Common\Cards;
use P5ych0\CardGames\Games\Preferans\PreferansModule;
use P5ych0\CardGames\Runtime\OrderedShuffle;
use P5ych0\CardGames\Runtime\RandomStream;
use RuntimeException;

final class PreferansScenario
{
    public static function registry(bool $leningrad = false, ?array $orders = null): GameRegistry
    {
        $factory = $orders === null ? null : static fn (int $hand, RandomStream $random): ShuffleStrategy
            => new OrderedShuffle($orders[$hand - 1] ?? throw new RuntimeException('No scripted shuffle for this hand.'));

        return new GameRegistry(
            [new PreferansModule($leningrad, $factory)],
            randomFactory: static fn (): RandomStream => RandomStream::seeded('preferans-scenario')
        );
    }

    public static function act(Session $game, string $actor, string $action, array $arguments = []): void
    {
        $game->act(new GameCommand($actor, $action, $game->revision(), $arguments));
    }

    public static function state(Session $game): array
    {
        return $game->snapshot()['state']['state'];
    }

    public static function deal(Session $game, int $cut = 4): void
    {
        self::shuffle($game);
        self::act($game, self::state($game)['actor'], 'cut', ['count' => $cut]);
        self::act($game, self::state($game)['dealer'], 'deal');
    }

    public static function shuffle(Session $game): void
    {
        if (self::state($game)['phase'] !== 'shuffle') {
            return;
        }
        $actor = self::state($game)['actor'];
        $choices = $game->view(new Viewer($actor))->actions['shuffle']->input->fields['type']->choices;
        self::act($game, $actor, 'shuffle', ['type' => isset($choices['custom']) ? 'custom' : 'uniform']);
    }

    public static function codes(Session $game, string $zone): array
    {
        $table = $game->snapshot()['state']['table'];

        return array_map(static fn (int $id): string => $table['deck']['cards'][$id]['code'], $table['zones'][$zone]);
    }

    public static function card(Session $game, string $actor, string $code): void
    {
        $choices = $game->view(new Viewer($actor))->actions['play']->input->fields['card']->choices;
        foreach ($choices as $id => $label) {
            if (str_starts_with($label, $code . ' ')) {
                self::act($game, $actor, 'play', ['card' => $id]);

                return;
            }
        }

        throw new RuntimeException('Scripted card is not legal: ' . $actor . ' / ' . $code);
    }

    public static function step(Session $game, string $mode = 'unopposed'): void
    {
        $s = self::state($game);
        $actor = $s['actor'];
        $actions = $game->view(new Viewer($actor))->actions;
        $arguments = [];
        if (isset($actions['shuffle'])) {
            self::shuffle($game);

            return;
        } elseif (isset($actions['cut'])) {
            $action = 'cut';
            $arguments = ['count' => 4];
        } elseif (isset($actions['deal'])) {
            $action = 'deal';
        } elseif ($s['phase'] === 'auction') {
            $action = $mode !== 'raspasy' && $s['bids'] === [] ? 'bid' : 'pass';
            $arguments = $action === 'bid' ? ['contract' => $mode === 'misere' ? 'misere' : '6S'] : [];
        } elseif (isset($actions['declare'])) {
            $action = 'declare';
            $arguments = ['contract' => $mode === 'misere' ? 'misere' : '6S',
                'discard' => array_slice(array_keys($actions['declare']->input->fields['discard']->choices), 0, 2)];
        } elseif (isset($actions['play'])) {
            $action = 'play';
            $arguments = ['card' => array_key_first($actions['play']->input->fields['card']->choices)];
        } elseif (isset($actions['next'])) {
            $action = 'next';
        } elseif (isset($actions['accept-half'])) {
            $action = 'accept-half';
        } elseif (isset($actions['open'])) {
            $action = 'open';
        } else {
            $action = self::defenceAction($actions, $s, $mode);
        }
        self::act($game, $actor, $action, $arguments);
    }

    private static function defenceAction(array $actions, array $state, string $mode): string
    {
        if (isset($actions['decline-whist'])) {
            return 'decline-whist';
        }

        return match ($mode) {
            'unopposed' => 'pass',
            'half' => isset($actions['half']) ? 'half' : 'pass',
            'open' => in_array('whist', $state['whists'], true) ? 'pass' : 'whist',
            default => 'whist',
        };
    }

    /** Turn a prescribed post-cut deal into the shuffler's pre-cut top-first IDs. */
    public static function order(array $hands, array $kitty, int $cut = 4): array
    {
        $codes = [];
        for ($pair = 0; $pair < 5; ++$pair) {
            foreach ($hands as $hand) {
                $codes = [...$codes, ...array_slice($hand, 2 * $pair, 2)];
            }
            if ($pair === 0) {
                $codes = [...$codes, ...$kitty];
            }
        }
        $ids = array_flip(array_column(Cards::pack(32), 'code'));
        $codes = [...array_slice($codes, -$cut), ...array_slice($codes, 0, -$cut)];

        return array_map(static fn (string $code): int => $ids[$code], $codes);
    }
}
