<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Console;

use DomainException;
use InvalidArgumentException;
use P5ych0\CardGames\Game\GameCommand;
use P5ych0\CardGames\Game\GameView;
use P5ych0\CardGames\Game\Session;
use P5ych0\CardGames\Game\Viewer;
use P5ych0\CardGames\Storage\SessionStore;

final class InteractiveRunner
{
    public const array CAPABILITIES = ['sequential-input', 'actor-selection', 'interactive-input'];

    public function __construct(private readonly SessionStore $store, private readonly TextRenderer $renderer)
    {
    }

    /** @param callable(): ?string $read
     *  @param callable(string): void $write
     */
    public function play(string $name, Viewer $viewer, callable $read, callable $write): void
    {
        $session = $this->store->load($name);
        while (true) {
            $session->definition->requireCapabilities(self::CAPABILITIES);
            $view = $session->view($viewer);
            $revision = $session->revision();
            $write("\n" . $this->renderer->render($view, $revision));
            if ($view->status->isTerminal()) {
                return;
            }
            if ($view->actions === [] || $viewer->playerId === null) {
                $write("No actions for this viewer. Resume after another participant or external event advances the game.\n");

                return;
            }
            $id = $this->chooseAction($view, $read, $write);
            if ($id === null) {
                return;
            }
            if ($id === '') {
                continue;
            }
            $arguments = (new ActionPrompt())->collect($view->actions[$id], $read, $write);
            if ($arguments === null) {
                $write("Action cancelled. The saved session is unchanged.\n");

                return;
            }
            try {
                $session = $this->store->update($name, static function (Session $current) use ($viewer, $id, $revision, $arguments): void {
                    $current->act(new GameCommand($viewer->playerId, $id, $revision, $arguments));
                });
            } catch (DomainException | InvalidArgumentException $error) {
                $write('Action rejected: ' . $error->getMessage() . "\n");
                $session = $this->store->load($name);
            }
        }
    }

    private function chooseAction(GameView $view, callable $read, callable $write): ?string
    {
        $write('Action (number or name, q to detach): ');
        $input = $read();
        if ($input === null || in_array(trim($input), ['q', 'quit'], true)) {
            $write("\nSession saved. Terminal detached; the game's pause policy is unchanged.\n");

            return null;
        }
        $id = trim($input);
        $ids = array_keys($view->actions);
        if (preg_match('/\A[1-9][0-9]{0,3}\z/', $id) === 1) {
            $id = $ids[(int) $id - 1] ?? '';
        }
        if (!isset($view->actions[$id])) {
            $write("Unknown action. Choose an action from the menu.\n");
            return '';
        }
        return $id;
    }

}
