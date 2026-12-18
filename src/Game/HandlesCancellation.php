<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Game;

/** Optional model rule for owner cancellation after gameplay. Payouts remain model-derived. */
interface HandlesCancellation
{
    public function cancel(): void;
}
