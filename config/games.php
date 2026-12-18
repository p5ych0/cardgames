<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Configuration;

use P5ych0\CardGames\Examples\Trainer\TrainerModule;
use P5ych0\CardGames\Game\GameRegistry;
use P5ych0\CardGames\Games\Durak\DurakModule;
use P5ych0\CardGames\Games\Holdem\HoldemModule;
use P5ych0\CardGames\Games\Preferans\PreferansModule;
use P5ych0\CardGames\Games\TwentyOne\TwentyOneModule;

// Register trusted model objects here, including models from Composer packages.
return new GameRegistry([
    new TrainerModule(),
    new DurakModule(),
    new DurakModule(transfer: true),
    new PreferansModule(),
    new PreferansModule(leningrad: true),
    new HoldemModule(),
    new TwentyOneModule(),
    new TwentyOneModule(blackjack: true),
]);
