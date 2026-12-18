<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Table;

use InvalidArgumentException;
use P5ych0\CardGames\Support\ScalarData;
use P5ych0\CardGames\Table\FundingTerms;
use P5ych0\CardGames\Table\TableConfig;
use P5ych0\CardGames\Table\TableMode;
use PHPUnit\Framework\TestCase;
use stdClass;

final class TableDataIsolationTest extends TestCase
{
    public function testReadonlyConfigBreaksCallerReferencesRecursively(): void
    {
        $stack = 600;
        $club = 'friendly';
        $count = 2;
        $config = new TableConfig('holdem', [&$count], new FundingTerms(TableMode::Practice, 600), ['stack' => &$stack],
            entryRequirements: ['club' => ['id' => &$club]]);
        $stack = 999;
        $club = 'another';
        $count = 9;
        self::assertSame(600, $config->options['stack']);
        self::assertSame('friendly', $config->entryRequirements['club']['id']);
        self::assertSame([2], $config->allowedPlayers);
    }

    public function testObjectsCannotHideMutableStateInImmutableConfiguration(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new TableConfig('holdem', [2], new FundingTerms(TableMode::Practice, 600), entryRequirements: ['request' => new stdClass()]);
    }

    public function testRecursiveArraysCannotEscapeTheDataDepthLimit(): void
    {
        $data = [];
        $data['recursive'] = &$data;
        $this->expectException(InvalidArgumentException::class);
        ScalarData::copy($data);
    }
}
