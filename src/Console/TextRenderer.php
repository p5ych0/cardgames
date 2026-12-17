<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Console;

use P5ych0\CardGames\Game\GameView;

final class TextRenderer
{
    public function render(GameView $view): string
    {
        $lines = [$view->title, ...$view->lines];
        if ($view->complete) {
            $lines[] = 'Session complete.';
        } else {
            $number = 1;
            foreach ($view->actions as $id => $label) {
                $lines[] = $number++ . '. ' . $label . ' [' . $id . ']';
            }
        }

        return implode("\n", $lines) . "\n";
    }
}
