<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Games\TwentyOne;

use P5ych0\CardGames\Game\GameCommand;
use P5ych0\CardGames\Game\GameRegistry;
use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Game\Session;
use P5ych0\CardGames\Game\Viewer;
use P5ych0\CardGames\Games\Common\Cards;
use P5ych0\CardGames\Games\TwentyOne\TwentyOneModule;
use P5ych0\CardGames\Tests\Support\OrderedCatalog;

final class BankingScenario
{
    public static function start(array $draws, int $players, array $options = []): array
    {
        $options = ['decks' => 3, 'cut' => false, 'shuffle' => 'ordered', ...$options];
        $cards = Cards::pack(52, $options['decks']);
        $catalog = OrderedCatalog::fromCodes($cards, $draws);
        $registry = new GameRegistry([new TwentyOneModule(true, $catalog)]);

        return [$registry, $registry->start('blackjack', GameSetup::numbered($players, $options))];
    }

    public static function act(Session $game, string $action, array $arguments = []): void
    {
        $actor = $game->snapshot()['state']['state']['actor'];
        $game->act(new GameCommand($actor, $action, $game->revision(), $arguments));
    }

    public static function finish(Session $game): void
    {
        while (!in_array($game->snapshot()['state']['state']['phase'], ['between', 'finished'], true)) {
            $actor = $game->snapshot()['state']['state']['actor'];
            $actions = $game->view(new Viewer($actor))->actions;
            $action = isset($actions['bet']) ? 'bet' : (isset($actions['decline']) ? 'decline' : 'stand');
            self::act($game, $action, $action === 'bet' ? ['amount' => $actions['bet']->input->fields['amount']->minimum] : []);
        }
    }
}
