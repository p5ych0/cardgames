<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Game;

interface ProvidesSettlement
{
    public function settlement(): GameSettlement;
}
