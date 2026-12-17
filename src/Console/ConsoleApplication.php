<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Console;

use DomainException;
use InvalidArgumentException;
use OutOfBoundsException;
use P5ych0\CardGames\Game\GameRegistry;
use P5ych0\CardGames\Game\Session;
use P5ych0\CardGames\Storage\SessionStore;
use Throwable;

final class ConsoleApplication
{
    public function __construct(private readonly GameRegistry $registry, private readonly SessionStore $store)
    {
    }

    /** @param list<string> $arguments
     *  @param callable(): ?string $read
     *  @param callable(string): void $write
     *  @param callable(string): void $error
     */
    public function run(array $arguments, callable $read, callable $write, callable $error): int
    {
        try {
            $this->execute($arguments, $read, $write);

            return 0;
        } catch (InvalidArgumentException $failure) {
            $error($failure->getMessage() . "\n");

            return 2;
        } catch (DomainException | OutOfBoundsException $failure) {
            $error($failure->getMessage() . "\n");

            return 1;
        } catch (Throwable) {
            $error("Operation failed. Check the private session directory and try again.\n");

            return 1;
        }
    }

    private function execute(array $arguments, callable $read, callable $write): void
    {
        $command = array_shift($arguments) ?? 'help';
        $renderer = new TextRenderer();
        if (in_array($command, ['help', '--help', '-h'], true) && $arguments === []) {
            $write(self::help());

            return;
        }
        if ($command === 'list' && $arguments === []) {
            foreach ($this->registry->available() as $id => $title) {
                $write($id . ' - ' . $title . "\n");
            }

            return;
        }
        if ($command === 'new' && count($arguments) >= 1) {
            $name = array_shift($arguments);
            $options = self::options($arguments);
            $game = $options['game'] ?? $this->registry->singleId();
            unset($options['game']);
            $session = $this->registry->start($game, $options);
            $this->store->create($name, $session);
            $write('Created session ' . $name . ".\n" . $renderer->render($session->view()));

            return;
        }
        if ($command === 'show' && count($arguments) === 1) {
            $write($renderer->render($this->store->load($arguments[0])->view()));

            return;
        }
        if ($command === 'act' && count($arguments) >= 2) {
            $name = array_shift($arguments);
            $action = array_shift($arguments);
            $options = self::options($arguments);
            $session = $this->store->update($name, static function (Session $current) use ($action, $options): void {
                $current->act($action, $options);
            });
            $write($renderer->render($session->view()));

            return;
        }
        if ($command === 'play' && count($arguments) === 1) {
            (new InteractiveRunner($this->store, $renderer))->play($arguments[0], $read, $write);

            return;
        }

        throw new InvalidArgumentException('Invalid command or arguments. Run help for usage.');
    }

    private static function options(array $arguments): array
    {
        $options = [];
        foreach ($arguments as $argument) {
            if (preg_match('/\A--([a-z][a-z0-9-]*)=(.+)\z/D', $argument, $match) !== 1
                || array_key_exists($match[1], $options)
            ) {
                throw new InvalidArgumentException('Options must be unique --name=value arguments.');
            }
            $options[$match[1]] = $match[2];
        }

        return $options;
    }

    private static function help(): string
    {
        return <<<'TEXT'
CardGames

  list                         List installed game modules
  new NAME [--game=ID]          Create a saved session using a registered model
           [--key=value]       Pass setup options to that model
  play NAME                    Play interactively; q saves and quits
  show NAME                    Show the player's view
  act NAME ACTION [--key=value] Perform and save one game action
  help                         Show this help

With one registered model, --game can be omitted. Each successful action is saved automatically.
Session names: 1-64 ASCII letters, digits, underscores or hyphens; start with a letter or digit.

TEXT;
    }
}
