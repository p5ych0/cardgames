<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Table;

enum StartPolicy: string
{
    case Owner = 'owner';
    case Unanimous = 'unanimous';
}
