<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Table;

enum TableVisibility: string
{
    case Public = 'public';
    case Private = 'private';
}
