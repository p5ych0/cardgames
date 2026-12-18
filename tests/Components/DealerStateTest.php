<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Components;

use InvalidArgumentException;
use P5ych0\CardDeck\Deck;
use P5ych0\CardGames\Components\Dealer;
use P5ych0\CardGames\Games\Common\Cards;
use P5ych0\CardGames\Runtime\RandomStream;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DealerStateTest extends TestCase
{
    public static function invalidRosters(): array
    {
        return [[[]], [['a', 'a']], [[1]], [['bad id']], [['key' => 'a']]];
    }

    #[DataProvider('invalidRosters')]
    public function testInvalidRostersAreRejected(array $players): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Dealer($players);
    }

    public static function invalidRounds(): array
    {
        return [
            [['seat' => 'outsider']], [['seat' => []]], [['cutter' => 'alice']], [['cutter' => Dealer::HOUSE]],
            [['cutter' => 'outsider']], [['cutter' => []]], [['minimum' => 0]], [['minimum' => '4']],
            [['maximum' => 3]], [['maximum' => '28']], [['phase' => 'unknown']], [['shuffle' => []]],
            [['shuffle' => 'uniform']], [['cut' => 4]], [['extra' => true]],
        ];
    }

    #[DataProvider('invalidRounds')]
    public function testMalformedPendingRoundIsRejected(array $changes): void
    {
        $dealer = new Dealer(['alice', 'bob']);
        $dealer->begin('alice', 'bob', 4, 28);
        $state = $dealer->snapshot();
        $state['rounds'][0] = array_replace($state['rounds'][0], $changes);
        $this->expectException(InvalidArgumentException::class);
        Dealer::restore($state, ['alice', 'bob']);
    }

    public static function corruptions(): array
    {
        return [['unknown-shuffle'], ['missing-cut'], ['cut-too-small'], ['cut-too-large'], ['cut-string'], ['cut-without-cutter'],
            ['unknown-preference'], ['missing-choice'], ['unfinished-history'], ['round-scalar'], ['round-map'], ['rounds-scalar'], ['too-many']];
    }

    #[DataProvider('corruptions')]
    public function testMalformedCompletedHistoryIsRejected(string $change): void
    {
        $dealer = new Dealer(['alice', 'bob']);
        $deck = Deck::from(Cards::pack(32));
        $dealer->begin('alice', 'bob', 4, 28);
        $dealer->shuffle($deck, RandomStream::seeded('history'), 'alice', 'uniform');
        $dealer->cut($deck, 'bob', 4);
        $dealer->complete('alice');
        $state = $dealer->snapshot();
        $state = self::corrupt($state, $change);
        $this->expectException(InvalidArgumentException::class);
        Dealer::restore($state, ['alice', 'bob']);
    }

    private static function corrupt(array $state, string $change): array
    {
        switch ($change) {
            case 'unknown-shuffle': $state['rounds'][0]['shuffle'] = 'unknown';
                break;
            case 'missing-cut': $state['rounds'][0]['cut'] = null;
                break;
            case 'cut-too-small': $state['rounds'][0]['cut'] = 3;
                break;
            case 'cut-too-large': $state['rounds'][0]['cut'] = 29;
                break;
            case 'cut-string': $state['rounds'][0]['cut'] = '4';
                break;
            case 'cut-without-cutter': $state['rounds'][0]['cutter'] = null;
                break;
            case 'unknown-preference': $state['choices']['alice'] = 'riffle';
                break;
            case 'missing-choice': unset($state['choices']['bob']);
                break;
            case 'unfinished-history':
                $state['rounds'][] = $state['rounds'][0];
                $state['rounds'][0]['phase'] = 'deal';
                break;
            case 'round-scalar': $state['rounds'][0] = 'bad';
                break;
            case 'round-map': $state['rounds'] = ['key' => $state['rounds'][0]];
                break;
            case 'rounds-scalar': $state['rounds'] = 'bad';
                break;
            case 'too-many': $state['rounds'] = array_fill(0, 1001, $state['rounds'][0]);
                break;
        }

        return $state;
    }
}
