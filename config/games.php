<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Configuration;

use P5ych0\CardGames\Examples\Trainer\TrainerModule;
use P5ych0\CardGames\Game\GameRegistry;
use P5ych0\CardGames\Games\Durak\DurakModule;
use P5ych0\CardGames\Games\Holdem\HoldemModule;
use P5ych0\CardGames\Games\Preferans\PreferansModule;
use P5ych0\CardGames\Games\TwentyOne\TwentyOneModule;

// Factories create session-owned modules, including models from Composer packages.
return new GameRegistry([
    static fn (): TrainerModule => new TrainerModule(),
    static fn (): DurakModule => new DurakModule(),
    static fn (): DurakModule => new DurakModule(transfer: true),
    static fn (): PreferansModule => new PreferansModule(),
    static fn (): PreferansModule => new PreferansModule(leningrad: true),
    static fn (): HoldemModule => new HoldemModule(),
    static fn (): TwentyOneModule => new TwentyOneModule(),
    static fn (): TwentyOneModule => new TwentyOneModule(blackjack: true),
]);
