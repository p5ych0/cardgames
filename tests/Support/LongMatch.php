<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Support;

use P5ych0\CardGames\Game\GameRegistry;
use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Game\Session;
use P5ych0\CardGames\Game\Viewer;
use P5ych0\CardGames\Storage\JsonSessionStore;
use P5ych0\CardGames\Tests\Games\Preferans\PreferansScenario;
use RuntimeException;

final class LongMatch
{
    private JsonSessionStore $store;
    private array $samples = [];

    public function __construct(private readonly GameRegistry $registry, private readonly string $directory)
    {
        $this->store = new JsonSessionStore($directory, $registry);
    }

    public function run(int $hands = 200): array
    {
        $game = $this->registry->start('preferans-sochi', GameSetup::numbered(3, [
            'pool' => 500, 'hands' => $hands, 'raspasy-progression' => 'flat',
        ]));
        $this->store->create('long', $game);
        $start = hrtime(true);
        $sizes = [];
        for ($hand = 1; $hand <= $hands; ++$hand) {
            $game = $this->store->update('long', fn (Session $session): mixed => $this->finishHand($session, $hand));
            if (in_array($hand, [1, 50, 180, 182, 199, 200], true)) {
                $this->verifyReload($game);
                clearstatcache(true, $this->directory . '/long.json');
                $sizes[$hand] = filesize($this->directory . '/long.json');
            }
        }

        return ['hands' => $game->snapshot()['state']['state']['hand'], 'sizes_bytes' => $sizes,
            'final_score' => (new LongMatchVerification())->verify($game),
            'ledger' => $game->snapshot()['state']['state']['ledger'], 'elapsed_seconds' => (hrtime(true) - $start) / 1000000000,
            'peak_bytes' => memory_get_peak_usage(true), 'terminal' => $game->view(new Viewer())->status->isTerminal()];
    }

    private function finishHand(Session $game, int $hand): void
    {
        if ($hand > 1) {
            PreferansScenario::step($game, 'raspasy');
        }
        while (!in_array(PreferansScenario::state($game)['phase'], ['between', 'finished'], true)) {
            $state = PreferansScenario::state($game);
            if (in_array($hand, [1, 50, 200], true) && count($state['log']) === 9 && count($state['trick']) === 2) {
                $this->samples[$hand] = $game->snapshot();
            }
            PreferansScenario::step($game, 'raspasy');
        }
        if (PreferansScenario::state($game)['hand'] !== $hand) {
            throw new RuntimeException('The match ended before its configured hand limit.');
        }
    }

    private function verifyReload(Session $original): void
    {
        $restored = $this->store->load('long');
        if ($original->snapshot() !== $restored->snapshot()) {
            throw new RuntimeException('The stored boundary changed the game.');
        }
        if (!$original->view(new Viewer())->status->isTerminal()) {
            $copy = $this->registry->restore($original->snapshot());
            PreferansScenario::step($copy, 'raspasy');
            PreferansScenario::step($restored, 'raspasy');
            if ($copy->snapshot() !== $restored->snapshot()) {
                throw new RuntimeException('The next command diverged after reload.');
            }
        }
    }

    public function samples(): array
    {
        return $this->samples;
    }
}
