<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Console;

use DomainException;
use InvalidArgumentException;
use OutOfBoundsException;
use P5ych0\CardGames\Game\GameCommand;
use P5ych0\CardGames\Game\GameRegistry;
use P5ych0\CardGames\Game\GameSetup;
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
            $error("Operation failed. Check model configuration and private session storage.\n");

            return 1;
        }
    }

    private function execute(array $arguments, callable $read, callable $write): void
    {
        $command = array_shift($arguments) ?? 'help';
        match (true) {
            in_array($command, ['help', '--help', '-h'], true) && $arguments === [] => $write(self::help()),
            $command === 'list' && $arguments === [] => $this->listModels($write),
            $command === 'info' && count($arguments) === 1
                => $write((new TextRenderer())->definition($this->registry->definition($arguments[0]))),
            $command === 'new' && count($arguments) >= 1 => $this->createSession($arguments, $write),
            in_array($command, ['show', 'play'], true) && count($arguments) >= 1
                => $this->showOrPlay($command, $arguments, $read, $write),
            $command === 'act' && count($arguments) >= 2 => $this->act($arguments, $write),
            default => throw new InvalidArgumentException('Invalid command or arguments. Run help for usage.'),
        };
    }

    private function listModels(callable $write): void
    {
        foreach ($this->registry->available() as $id => $definition) {
            $write($id . ' - ' . $definition->title . "\n");
        }
    }

    private function createSession(array $arguments, callable $write): void
    {
        $renderer = new TextRenderer();
        $name = array_shift($arguments);
        $options = Arguments::options($arguments);
        $id = $options['game'] ?? $this->registry->singleId();
        unset($options['game']);
        $definition = $this->registry->definition($id);
        $definition->requireCapabilities(InteractiveRunner::CAPABILITIES);
        $count = isset($options['players']) ? Arguments::integer($options['players']) : $definition->players->default;
        unset($options['players']);
        $definition->players->requireCount($count);
        $viewer = Arguments::viewer($options);
        $setup = GameSetup::numbered($count, $definition->options->decode($options));
        if ($viewer->playerId !== null) {
            $setup->player($viewer->playerId);
        }
        $session = $this->registry->start($id, $setup);
        $view = $session->view($viewer);
        $this->store->create($name, $session);
        $write('Created session ' . $name . ".\n" . $renderer->render($view, $session->revision()));
    }

    private function showOrPlay(string $command, array $arguments, callable $read, callable $write): void
    {
        $renderer = new TextRenderer();
        $name = array_shift($arguments);
        $options = Arguments::options($arguments);
        $viewer = Arguments::viewer($options, $command === 'play');
        if ($options !== []) {
            throw new InvalidArgumentException('Only --as is accepted by show and play.');
        }
        if ($command === 'play') {
            (new InteractiveRunner($this->store, $renderer))->play($name, $viewer, $read, $write);
        } else {
            $session = $this->store->load($name);
            $write($renderer->render($session->view($viewer), $session->revision()));
        }
    }

    private function act(array $arguments, callable $write): void
    {
        $renderer = new TextRenderer();
        $name = array_shift($arguments);
        $action = array_shift($arguments);
        $options = Arguments::options($arguments);
        $viewer = Arguments::viewer($options, true);
        if (!isset($options['revision'])) {
            throw new InvalidArgumentException('Supply the displayed state revision with --revision=N.');
        }
        $revision = Arguments::integer($options['revision']);
        unset($options['revision']);
        $session = $this->store->update($name, static function (Session $current) use ($viewer, $action, $revision, $options): void {
            $current->definition->requireCapabilities(InteractiveRunner::CAPABILITIES);
            $input = $current->view($viewer)->action($action)->input->decode($options);
            $current->act(new GameCommand($viewer->playerId, $action, $revision, $input));
        });
        $write($renderer->render($session->view($viewer), $session->revision()));
    }

    private static function help(): string
    {
        return <<<'TEXT'
CardGames

  list                                      List registered models
  info GAME                                 Describe player limits, setup options and rules
  new NAME [--game=ID] [--players=N]          Create a session with model defaults
           [--as=p1] [--key=value]           Select a view and pass model setup options
  show NAME [--as=p1]                        Show a player view, or the spectator view by default
  play NAME --as=p1                          Play as one participant; q detaches the terminal
  act NAME ACTION --as=p1 --revision=N       Submit one command against the displayed revision
                  [--key=value]             Supply model-defined action inputs
  help                                      Show this help

With one registered model, --game can be omitted. Numbered players have IDs p1, p2, ...
Every successful action is saved. A repeated or stale revision is rejected.
Interactive fields accept /cancel or end of input to leave without applying the action.
Actor selection is for a trusted local terminal; it is not network authentication.
Session names: 1-64 ASCII letters, digits, underscores or hyphens; start with a letter or digit.

TEXT;
    }
}
