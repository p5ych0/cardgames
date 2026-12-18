<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Game;

/** Optional model policy, computed from validated game state rather than host action names. */
interface RefundableBeforePlay
{
    public function canRefundOriginalContributions(): bool;
}
