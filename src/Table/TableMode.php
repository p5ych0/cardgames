<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Table;

enum TableMode: string
{
    case ScoreOnly = 'score_only';
    case Practice = 'practice';
    case ProfileReserved = 'profile_reserved';
}
