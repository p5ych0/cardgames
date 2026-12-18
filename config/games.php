<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Configuration;

use P5ych0\CardGames\Examples\Trainer\TrainerModule;
use P5ych0\CardGames\Game\GameRegistry;

// Register trusted model objects here, including models from Composer packages.
return new GameRegistry([new TrainerModule()]);
