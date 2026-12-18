<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Game;

use P5ych0\CardGames\Game\GameRegistry;
use P5ych0\CardGames\Games\Durak\DurakModule;
use P5ych0\CardGames\Games\Holdem\HoldemModule;
use P5ych0\CardGames\Games\Preferans\PreferansModule;
use P5ych0\CardGames\Games\TwentyOne\TwentyOneModule;
use P5ych0\CardGames\Runtime\RandomStream;
use P5ych0\CardGames\Tests\Support\DealScenario;
use PHPUnit\Framework\TestCase;

final class BundledWorkerTest extends TestCase
{
    public function testSevenProfilesShareOneRegistryWithoutSharingGameState(): void
    {
        $random = RandomStream::seeded('one-worker');
        $registry = new GameRegistry([
            static fn (): DurakModule => new DurakModule(),
            static fn (): DurakModule => new DurakModule(transfer: true),
            static fn (): PreferansModule => new PreferansModule(),
            static fn (): PreferansModule => new PreferansModule(leningrad: true),
            static fn (): HoldemModule => new HoldemModule(),
            static fn (): TwentyOneModule => new TwentyOneModule(),
            static fn (): TwentyOneModule => new TwentyOneModule(blackjack: true),
        ], randomFactory: static fn (): RandomStream => $random);
        $sessions = $snapshots = [];
        foreach (array_keys($registry->available()) as $id) {
            $sessions[$id] = $registry->start($id);
            $snapshots[$id] = $sessions[$id]->snapshot();
        }
        foreach ($sessions as $id => $session) {
            DealScenario::finish($session);
            $snapshots[$id] = $session->snapshot();
            foreach ($sessions as $other => $untouched) {
                self::assertSame($snapshots[$other], $untouched->snapshot());
            }
            self::assertSame($snapshots[$id], $registry->restore($snapshots[$id])->snapshot());
        }
        self::assertSame(0, $random->snapshot()['counter']);
    }
}
