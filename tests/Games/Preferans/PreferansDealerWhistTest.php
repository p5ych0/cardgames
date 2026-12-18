<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Games\Preferans;

use DomainException;
use InvalidArgumentException;
use P5ych0\CardGames\Game\GameRegistry;
use P5ych0\CardGames\Game\GameSetup;
use P5ych0\CardGames\Game\Session;
use P5ych0\CardGames\Game\Viewer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PreferansDealerWhistTest extends TestCase
{
    public static function variants(): array
    {
        return [[false, false], [false, true], [true, false], [true, true]];
    }

    #[DataProvider('variants')]
    public function testDealerReturnsHalfWhistWithPrivateOrOpenHandControl(bool $leningrad, bool $open): void
    {
        [$registry, $game] = $this->offered($leningrad);
        PreferansScenario::act($game, 'p4', 'inspect-hand', ['hand' => 'p3']);
        $game = $registry->restore($game->snapshot());
        PreferansScenario::act($game, 'p4', 'return-whist');
        PreferansScenario::act($game, 'p4', $open ? 'open' : 'closed');
        for ($step = 0; $step < 30; ++$step) {
            $game = $registry->restore($game->snapshot());
            $state = PreferansScenario::state($game);
            $controlled = $state['turn'] === 'p3' || ($open && $state['turn'] === 'p2');
            self::assertSame($controlled ? 'p4' : $state['turn'], $state['actor']);
            $choices = $game->view(new Viewer($state['actor']))->actions['play']->input->fields['card']->choices;
            PreferansScenario::act($game, $state['actor'], 'play', ['card' => array_key_first($choices)]);
        }
        $state = PreferansScenario::state($game);
        self::assertSame('finished', $state['phase']);
        self::assertSame(['p4'], $state['history'][0]['whisters']);
        self::assertSame('p3', $state['history'][0]['excluded']);
        self::assertSame(0, $state['ledger']['whists']['p3']['p1']);
        self::assertSame(0, $state['ledger']['mountain']['p3']);
        self::assertSame($game->snapshot(), $registry->restore($game->snapshot())->snapshot());
    }

    public function testOnlyDealerSeesOneInspectedHandAndCannotInspectAnother(): void
    {
        [$registry, $game] = $this->offered();
        PreferansScenario::act($game, 'p4', 'inspect-hand', ['hand' => 'p2']);
        $game = $registry->restore($game->snapshot());
        $cards = implode(', ', PreferansScenario::codes($game, 'hand-p2'));
        self::assertStringContainsString('p2: ' . $cards, implode('\n', $game->view(new Viewer('p4'))->lines));
        foreach ([null, 'p1', 'p3'] as $viewer) {
            self::assertStringContainsString('p2: 10 cards', implode('\n', $game->view(new Viewer($viewer))->lines));
        }
        $before = $game->snapshot();
        try {
            PreferansScenario::act($game, 'p4', 'inspect-hand', ['hand' => 'p3']);
            self::fail('A second private inspection was accepted.');
        } catch (DomainException) {
            self::assertSame($before, $game->snapshot());
        }
        PreferansScenario::act($game, 'p4', 'decline-whist');
        self::assertSame(4, PreferansScenario::state($game)['ledger']['whists']['p3']['p1']);
        self::assertSame($game->snapshot(), $registry->restore($game->snapshot())->snapshot());
    }

    public function testTwoPassesOnHighContractOfferDealerTheLastWhist(): void
    {
        [$registry, $game] = $this->offered(contract: '8S');
        self::assertSame('dealer-offer', PreferansScenario::state($game)['phase']);
        PreferansScenario::act($game, 'p4', 'decline-whist');
        self::assertSame('unopposed', PreferansScenario::state($game)['history'][0]['resolution']);
        self::assertSame($game->snapshot(), $registry->restore($game->snapshot())->snapshot());
    }

    public static function corruptions(): array
    {
        return [['dealer_hand', 'p1'], ['dealer_offer', 'played'], ['actor', 'p2'], ['excluded', 'p3']];
    }

    #[DataProvider('corruptions')]
    public function testMalformedDealerDecisionCannotRestore(string $key, string $value): void
    {
        [$registry, $game] = $this->offered();
        $snapshot = $game->snapshot();
        $snapshot['state']['state'][$key] = $value;
        $this->expectException(InvalidArgumentException::class);
        $registry->restore($snapshot);
    }

    /** @return array{GameRegistry, Session} */
    private function offered(bool $leningrad = false, string $contract = '6S'): array
    {
        $registry = PreferansScenario::registry($leningrad);
        $game = $registry->start($leningrad ? 'preferans-leningrad' : 'preferans-sochi', GameSetup::numbered(4, ['hands' => 1]));
        PreferansScenario::deal($game);
        PreferansScenario::act($game, 'p1', 'bid', ['contract' => $contract]);
        PreferansScenario::act($game, 'p2', 'pass');
        PreferansScenario::act($game, 'p3', 'pass');
        $choices = $game->view(new Viewer('p1'))->actions['declare']->input->fields['discard']->choices;
        PreferansScenario::act($game, 'p1', 'declare', ['contract' => $contract, 'discard' => array_slice(array_keys($choices), 0, 2)]);
        PreferansScenario::act($game, 'p2', 'pass');
        PreferansScenario::act($game, 'p3', $contract === '6S' ? 'half' : 'pass');
        if ($contract === '6S') {
            PreferansScenario::act($game, 'p2', 'accept-half');
        }

        return [$registry, $game];
    }
}
