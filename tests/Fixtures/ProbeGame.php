<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Fixtures;

use Closure;
use DomainException;
use P5ych0\CardGames\Game\ActionDefinition;
use P5ych0\CardGames\Game\Game;
use P5ych0\CardGames\Game\GameCommand;
use P5ych0\CardGames\Game\GameStatus;
use P5ych0\CardGames\Game\GameView;
use P5ych0\CardGames\Game\Viewer;
use P5ych0\CardGames\Runtime\GameServices;

/** Deliberately misbehaving paths exercise the host's transactional boundary. */
final class ProbeGame implements Game
{
    public function __construct(
        private int $value,
        private readonly GameServices $services,
        private readonly bool $mutatingView,
        private readonly bool $spectatorActions,
        private readonly ?Closure $onAct = null,
    ) {
    }

    public function view(Viewer $viewer): GameView
    {
        if ($this->mutatingView) {
            ++$this->value;
            $this->services->random->integer(0, 10);
        }

        return new GameView(
            'Probe',
            'playing',
            GameStatus::Active,
            ['Value: ' . $this->value],
            $viewer->playerId === null && !$this->spectatorActions ? [] : [new ActionDefinition('advance', 'Advance'),
                new ActionDefinition('fail', 'Fail after mutation'), new ActionDefinition('corrupt', 'Produce an invalid state')]
        );
    }

    public function act(GameCommand $command): void
    {
        ($this->onAct ?? static function (): void {
        })();
        ++$this->value;
        $this->services->random->integer(0, 10);
        if ($command->action === 'fail') {
            throw new DomainException('Deliberate rule rejection after mutation.');
        }
        if ($command->action === 'corrupt') {
            $this->value = -1;
        }
    }

    public function snapshot(): array
    {
        return ['value' => $this->value];
    }
}
