<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Console;

use InvalidArgumentException;
use P5ych0\CardGames\Support\Validate;
use P5ych0\CardGames\Table\FundingTerms;
use P5ych0\CardGames\Table\TableActor;
use P5ych0\CardGames\Table\TableCommand;
use P5ych0\CardGames\Table\TableConfig;
use P5ych0\CardGames\Table\TableFilter;
use P5ych0\CardGames\Table\TableMode;
use P5ych0\CardGames\Table\TableOperation;
use P5ych0\CardGames\Table\TableService;
use P5ych0\CardGames\Table\TableStatus;
use P5ych0\CardGames\Table\TableView;

/** A trusted, local-only adapter; --as is not server authentication. */
final readonly class TableApplication
{
    public function __construct(private TableService $service)
    {
    }

    public function run(array $arguments): array
    {
        $operation = $arguments[0] ?? throw new InvalidArgumentException('Use create, list, show, join, leave, ready, start, act, ready-next or close.');
        $id = $operation === 'list' ? null : ($arguments[1] ?? throw new InvalidArgumentException('A table ID is required.'));
        $options = Arguments::options(array_slice($arguments, $operation === 'list' ? 1 : 2));
        $actor = $this->actor($options);
        if ($operation === 'list') {
            return $this->listing($actor, $options);
        }
        if ($operation === 'create') {
            return $this->create($id, $actor, $options)->toArray();
        }
        if ($operation === 'show') {
            Validate::keys($options, []);

            return $this->service->view($id, $actor)->toArray();
        }
        $options += ['arguments' => '{}'];
        Validate::keys($options, ['revision', 'arguments']);
        $command = new TableCommand($id, Arguments::integer($options['revision']), TableOperation::from($operation), $this->json($options['arguments']));

        return $this->service->execute($command, $actor)->toArray();
    }

    private function actor(array &$options): TableActor
    {
        $id = $options['as'] ?? null;
        $name = $options['name'] ?? $id;
        $controller = $options['controller'] ?? 'local';
        unset($options['as'], $options['name'], $options['controller']);

        return $id === null ? TableActor::system() : TableActor::authenticated($id, $controller, $name);
    }

    private function create(string $id, TableActor $actor, array $options): TableView
    {
        $options += ['mode' => 'score_only', 'buy-in' => '0', 'options' => '{}'];
        Validate::keys($options, ['profile', 'players', 'mode', 'buy-in', 'options']);
        $players = array_map(Arguments::integer(...), explode(',', $options['players']));
        $config = new TableConfig($options['profile'], $players,
            new FundingTerms(TableMode::from($options['mode']), Arguments::integer($options['buy-in'])), $this->json($options['options']));

        return $this->service->create($actor, $config, $id);
    }

    private function listing(TableActor $actor, array $options): array
    {
        if (array_diff(array_keys($options), ['profile', 'status', 'free']) !== []
            || (isset($options['free']) && !in_array($options['free'], ['true', 'false'], true))
        ) {
            throw new InvalidArgumentException('Supported filters: --profile, --status, --free=true|false.');
        }
        $filter = new TableFilter($options['profile'] ?? null, isset($options['status']) ? TableStatus::from($options['status']) : null,
            ($options['free'] ?? 'false') === 'true');

        return array_map(static fn (TableView $view): array => $view->toArray(), $this->service->list($actor, $filter));
    }

    private function json(string $json): array
    {
        $data = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
        if (!is_array($data)) {
            throw new InvalidArgumentException('Expected a JSON object.');
        }

        return $data;
    }
}
