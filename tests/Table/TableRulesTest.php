<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Table;

use InvalidArgumentException;
use P5ych0\CardGames\Table\FundingTerms;
use P5ych0\CardGames\Table\TableConfig;
use P5ych0\CardGames\Table\TableMode;
use P5ych0\CardGames\Table\TableRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TableRulesTest extends TestCase
{
    public function testFixedHoldemTermsGenerateOneStackAndPreserveDiscreteRosterSizes(): void
    {
        $config = $this->rules()->normalize(new TableConfig('holdem', [4, 2], new FundingTerms(TableMode::ProfileReserved, 1000)));
        self::assertSame([2, 4], $config->allowedPlayers);
        self::assertSame(4, $config->capacity());
        self::assertSame(1000, $config->options['stack']);
        self::assertSame('house', $config->options['dealer']);
        self::assertSame('uniform', $config->options['shuffle']);
        self::assertFalse($config->options['cut']);
        self::assertSame($config->fingerprint(), $this->rules()->normalize($config)->fingerprint());
    }

    public function testDependentShoeConstraintsExposeOnlyFeasibleRosterSizes(): void
    {
        $config = $this->rules()->normalize(new TableConfig('blackjack', range(1, 7), new FundingTerms(TableMode::Practice, 500),
            ['decks' => 2, 'max-split-hands' => 4]));
        self::assertSame(range(1, 5), $config->allowedPlayers);
        self::assertSame($config->fingerprint(), $this->rules()->normalize($config)->fingerprint());
        $this->expectException(InvalidArgumentException::class);
        $this->rules()->normalize(new TableConfig('blackjack', [7], $config->funding, ['decks' => 2, 'max-split-hands' => 4]));
    }

    public function testOrdinaryDurakHidesTransferRuleAndTrainerNeedsNoFunds(): void
    {
        $durak = $this->rules()->normalize(new TableConfig('durak', [2, 3, 4, 5, 6], new FundingTerms(TableMode::ScoreOnly)));
        self::assertArrayNotHasKey('transfer-first', $durak->options);
        $trainer = $this->rules()->normalize(new TableConfig('trainer', [3], new FundingTerms(TableMode::ScoreOnly)));
        self::assertSame([3], $trainer->allowedPlayers);
        self::assertSame(0, $trainer->funding->buyIn);
    }

    public function testOrdinaryDurakRejectsTransferOnlyOptionsEvenAtTheirDefault(): void
    {
        $config = new TableConfig('durak', [2], new FundingTerms(TableMode::ScoreOnly), ['transfer-first' => true]);
        $this->expectException(InvalidArgumentException::class);
        $this->rules()->normalize($config);
    }

    public static function invalidOptions(): array
    {
        return [[['stack' => 999]], [['dealer' => 'players']], [['cut' => true]], [['shuffle' => 'hindu']], [['small-blind' => 10]]];
    }

    #[DataProvider('invalidOptions')]
    public function testConflictingFixedOrMandatoryOptionsAreRejected(array $options): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->rules()->normalize(new TableConfig('holdem', [2], new FundingTerms(TableMode::ProfileReserved, 1000), $options));
    }

    public function testAnteWarningDoesNotSilentlyChangeExplicitRules(): void
    {
        $config = $this->rules()->normalize(new TableConfig('holdem', [2], new FundingTerms(TableMode::Practice, 100), ['ante' => 100]));
        self::assertSame(100, $config->options['ante']);
        self::assertCount(1, $config->warnings);
    }

    private function rules(): TableRules
    {
        return new TableRules(require dirname(__DIR__, 2) . '/config/tables.php');
    }
}
