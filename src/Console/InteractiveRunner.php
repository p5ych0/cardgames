<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Console;

use DomainException;
use InvalidArgumentException;
use P5ych0\CardGames\Game\Session;
use P5ych0\CardGames\Storage\SessionStore;

final class InteractiveRunner
{
    public function __construct(private readonly SessionStore $store, private readonly TextRenderer $renderer)
    {
    }

    /** @param callable(): ?string $read
     *  @param callable(string): void $write
     */
    public function play(string $name, callable $read, callable $write): void
    {
        $session = $this->store->load($name);
        while (true) {
            $view = $session->view();
            $write("\n" . $this->renderer->render($view));
            if ($view->complete) {
                return;
            }
            $write('Action (number or name, q to save and quit): ');
            $input = $read();
            if ($input === null || in_array(trim($input), ['q', 'quit'], true)) {
                $write("\nSession saved. Resume with play " . $name . ".\n");

                return;
            }
            $action = trim($input);
            $ids = array_keys($view->actions);
            if (preg_match('/\A[1-9][0-9]{0,3}\z/', $action) === 1) {
                $action = $ids[(int) $action - 1] ?? '';
            }
            if (!isset($view->actions[$action])) {
                $write("Unknown action. Choose an action from the menu.\n");
                continue;
            }
            try {
                $session = $this->store->update($name, static function (Session $current) use ($action): void {
                    $current->act($action);
                });
            } catch (DomainException | InvalidArgumentException $error) {
                $write('Action rejected: ' . $error->getMessage() . "\n");
                $session = $this->store->load($name);
            }
        }
    }
}
