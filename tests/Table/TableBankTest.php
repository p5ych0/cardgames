<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Table;

use DomainException;
use InvalidArgumentException;
use P5ych0\CardGames\Table\FundingAmount;
use P5ych0\CardGames\Table\FundingTerms;
use P5ych0\CardGames\Table\HouseAccount;
use P5ych0\CardGames\Table\ParticipantScore;
use P5ych0\CardGames\Table\ReservationRequest;
use P5ych0\CardGames\Table\Seat;
use P5ych0\CardGames\Table\SettlementEntry;
use P5ych0\CardGames\Table\TableActor;
use P5ych0\CardGames\Table\TableCodec;
use P5ych0\CardGames\Table\TableConfig;
use P5ych0\CardGames\Table\TableMode;
use P5ych0\CardGames\Table\TableOperation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TableBankTest extends TestCase
{
    public function testBankCannotAuthenticateAsASeatedParticipant(): void
    {
        $this->expectException(InvalidArgumentException::class);
        TableActor::authenticated(HouseAccount::forOwner('organizer'), 'device', 'Bank');
    }

    public function testBankCannotOccupyAnUnfundedSeat(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Seat(1, HouseAccount::forOwner('organizer'), 'Bank', 'device', 'person', 0);
    }

    public function testBankCannotReceiveAParticipantScore(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new ParticipantScore(HouseAccount::forOwner('organizer'), 'match', []);
    }

    public static function inconsistentAccounts(): iterable
    {
        yield 'personal account for bank' => ['organizer', 'house'];
        yield 'bank account for player' => [HouseAccount::forOwner('organizer'), '1'];
    }

    #[DataProvider('inconsistentAccounts')]
    public function testReservationRequiresTheCorrectAccountForItsSeat(string $account, string $seat): void
    {
        $this->expectException(InvalidArgumentException::class);
        new ReservationRequest('hold', $account, 'table', 'participation', $seat, FundingAmount::wholeChips(10), 10);
    }

    public static function inconsistentEntries(): iterable
    {
        foreach (self::inconsistentAccounts() as $label => [$account, $seat]) {
            yield $label => [$account, $seat, $seat === 'house'];
        }
        yield 'personal role for house seat' => ['organizer', 'house', false];
        yield 'house role for player seat' => [HouseAccount::forOwner('organizer'), '1', true];
    }

    #[DataProvider('inconsistentEntries')]
    public function testSettlementRequiresMatchingSeatRoleAndAccount(string $account, string $seat, bool $house): void
    {
        $amount = FundingAmount::wholeChips(10);
        $this->expectException(InvalidArgumentException::class);
        new SettlementEntry($account, 'participation', $seat, $amount, $amount, 'hold', $house);
    }

    public static function invalidHistory(): iterable
    {
        yield 'unrelated bank' => ['unrelated'];
        yield 'personal account' => ['personal'];
        yield 'missing bank' => ['missing'];
        yield 'missing participant' => ['alone'];
        yield 'two banks' => ['duplicate'];
        yield 'wrong profile' => ['profile'];
    }

    #[DataProvider('invalidHistory')]
    public function testHistoryRequiresExactlyTheOwnersBankForBlackjack(string $change): void
    {
        $s = new TableScenario();
        $table = $s->create(config: $this->config());
        $table = $s->send($table, $s->alice, TableOperation::Join, ['seat' => 1, 'invite' => null]);
        $table = $s->send($table, $s->alice, TableOperation::Ready);
        $table = $s->send($table, $s->owner, TableOperation::Start);
        $table = $s->send($table, $s->owner, TableOperation::Cancel);
        $table = $s->send($table, TableActor::system(), TableOperation::Settle);
        $s->service->configure($table->id, $table->revision, $s->owner,
            new TableConfig('holdem', [2], new FundingTerms(TableMode::Practice, 500)));
        $data = $s->store->find($table->id)->toArray();
        $codec = new TableCodec($s->rules);
        self::assertSame($data, $codec->decode($data)->toArray());
        $plan = &$data['history'][0];
        match ($change) {
            'unrelated' => $plan['entries'][1]['player_id'] = HouseAccount::forOwner('other-owner'),
            'personal' => $plan['entries'][1]['player_id'] = $s->owner->playerId,
            'missing' => array_pop($plan['entries']),
            'alone' => array_shift($plan['entries']),
            'duplicate' => $plan['entries'][] = array_replace($plan['entries'][1], [
                'participation_id' => 'other-bank', 'reservation_id' => 'another-hold',
                'player_id' => HouseAccount::forOwner('other-owner'),
            ]),
            'profile' => $plan['match']['profile'] = 'holdem',
        };
        $this->expectException(InvalidArgumentException::class);
        $codec->decode($data);
    }

    public function testRestorationRejectsUsingThePersonalAccountForTheBank(): void
    {
        $s = new TableScenario();
        $table = $s->create(config: $this->config());
        $table = $s->send($table, $s->owner, TableOperation::Join, ['seat' => 1, 'invite' => null]);
        $table = $s->send($table, $s->owner, TableOperation::Ready);
        $table = $s->send($table, $s->owner, TableOperation::Start);
        $data = $s->store->find($table->id)->toArray();
        self::assertSame(19000, $s->funds->available[$s->owner->playerId]);
        self::assertSame(19910, $s->funds->available[HouseAccount::forOwner($s->owner->playerId)]);
        $data['match']['house_reservation']['request']['player_id'] = $s->owner->playerId;
        $this->expectException(InvalidArgumentException::class);
        (new TableCodec($s->rules))->decode($data);
    }

    private function config(): TableConfig
    {
        return new TableConfig('blackjack', [1], new FundingTerms(TableMode::ProfileReserved, 500),
            ['bank' => 45, 'min-bet' => 10, 'max-bet' => 100, 'hands' => 1, 'bank-policy' => 'reserve_minimum_for_pending_seats']);
    }

    public function testHouseBankIsReservedInFullAndReturnedSeparatelyFromPlayerFunds(): void
    {
        $scenario = new TableScenario();
        $table = $scenario->create(config: $this->config());
        $table = $scenario->send($table, $scenario->alice, TableOperation::Join, ['seat' => 1, 'invite' => null]);
        $table = $scenario->send($table, $scenario->alice, TableOperation::Ready);
        $table = $scenario->send($table, $scenario->owner, TableOperation::Start);
        self::assertSame(20000, $scenario->funds->available[$scenario->owner->playerId]);
        self::assertSame(19910, $scenario->funds->available[HouseAccount::forOwner($scenario->owner->playerId)]);
        self::assertSame(2000, $scenario->funds->available[$scenario->alice->playerId]);
        self::assertCount(2, $scenario->funds->holds);
        $table = $scenario->send($table, $scenario->alice, TableOperation::Act, ['session_id' => $table->sessionId,
            'session_revision' => 0, 'action' => 'sit-out', 'arguments' => []]);
        $plan = $scenario->store->find($table->id)->settlement();
        self::assertSame([false, true], array_column($plan->toArray()['entries'], 'house'));
        self::assertSame(HouseAccount::forOwner($scenario->owner->playerId), $plan->entries[1]->playerId);
        self::assertSame(90, $plan->entries[1]->initial->units);
        self::assertSame(90, $plan->entries[1]->returned->units);
        $scenario->send($table, TableActor::system(), TableOperation::Settle);
        self::assertSame(20000, $scenario->funds->available[HouseAccount::forOwner($scenario->owner->playerId)]);
        self::assertSame(3000, $scenario->funds->available[$scenario->alice->playerId]);
    }

    public function testInsufficientHouseBankLeavesNoActiveReserveOrHalfCreatedSession(): void
    {
        $scenario = new TableScenario();
        $scenario->funds->available[HouseAccount::forOwner($scenario->owner->playerId)] = 89;
        $table = $scenario->create(config: $this->config());
        $table = $scenario->send($table, $scenario->alice, TableOperation::Join, ['seat' => 1, 'invite' => null]);
        $table = $scenario->send($table, $scenario->alice, TableOperation::Ready);
        $before = [$scenario->store->capture(), $scenario->funds->capture()];
        try {
            $scenario->send($table, $scenario->owner, TableOperation::Start);
            self::fail('A match started without its house bank.');
        } catch (DomainException) {
            self::assertSame($before, [$scenario->store->capture(), $scenario->funds->capture()]);
            self::assertNull($scenario->store->find($table->id)->match());
        }
    }
}
