<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Games\Preferans;

use P5ych0\CardGames\Games\Common\Cards;
use P5ych0\CardGames\Games\Common\Seats;

final readonly class PreferansPlay
{
    public function __construct(private PreferansGame $game)
    {
    }

    public function bid(string $actor, string $bid): void
    {
        $game = $this->game;
        $state = &$game->state;
        $state['bids'][] = ['actor' => $actor, 'bid' => $bid];
        $auction = $this->auction();
        if (!$auction['complete']) {
            $state['actor'] = $auction['actor'];

            return;
        }
        $state['kitty'] = $game->table->codes('kitty');
        if ($auction['leader'] === '') {
            $state['contract'] = 'raspasy';
            $this->begin(false);
        } else {
            $state['declarer'] = $state['actor'] = $auction['leader'];
            $game->table->moveAll('kitty', Seats::hand($state['declarer']));
            $state['phase'] = 'declare';
        }
    }

    public function declare(string $contract, array $discard): void
    {
        $game = $this->game;
        $state = &$game->state;
        foreach ($discard as $value) {
            $zone = Seats::hand($state['declarer']);
            $game->table->move($game->table->select($value, $zone), $zone, 'discard');
        }
        $state['contract'] = $contract;
        if ($contract === 'misere') {
            $this->begin(count($game->setup->players) === 2 || ($game->setup->options['misere-open'] && $state['first'] !== $state['declarer']));
        } else {
            $state['phase'] = 'whist';
            $state['actor'] = $this->defenders()[0];
        }
    }

    public function whist(string $actor, string $choice): void
    {
        $game = $this->game;
        $state = &$game->state;
        $defenders = $this->defenders();
        if (count($game->setup->players) === 2) {
            $this->twoPlayerWhist($actor, $choice);

            return;
        }
        if ($state['phase'] === 'half') {
            $this->answerHalfWhist($actor, $choice);

            return;
        }
        if ($choice === 'half') {
            $state['half_whister'] = $actor;
            $state['whists'][$actor] = 'half';
            $state['phase'] = 'half';
            $state['actor'] = $defenders[0] === $actor ? $defenders[1] : $defenders[0];

            return;
        }
        $state['whists'][$actor] = $choice;
        if ($state['whists'][$defenders[1]] === '') {
            $state['actor'] = $defenders[1];

            return;
        }
        $whisters = $this->whisters();
        if ($whisters === []) {
            (new PreferansDealerWhist($game))->offer('unopposed');
        } elseif (count($whisters) === 2) {
            $this->begin(false);
        } else {
            $state['phase'] = 'mode';
            $state['actor'] = $whisters[0];
        }
    }

    private function twoPlayerWhist(string $actor, string $choice): void
    {
        $game = $this->game;
        $game->state['whists'][$actor] = $choice;
        $game->state['half_whister'] = $choice === 'half' ? $actor : '';
        if ($choice === 'whist') {
            $this->begin(true);
        } else {
            $this->finish($choice === 'half' ? 'half' : 'unopposed');
        }
    }

    private function answerHalfWhist(string $actor, string $choice): void
    {
        $game = $this->game;
        if ($choice === 'accept-half') {
            (new PreferansDealerWhist($game))->offer('half');

            return;
        }
        $state = &$game->state;
        $state['excluded'] = $state['half_whister'];
        $state['whists'][$state['half_whister']] = 'pass';
        $state['whists'][$actor] = 'whist';
        $state['phase'] = 'mode';
    }

    public function begin(bool $open): void
    {
        $game = $this->game;
        $game->state['phase'] = 'play';
        $game->state['open'] = $open;
        $this->lead();
    }

    public function play(string $value): void
    {
        $game = $this->game;
        $state = &$game->state;
        $zone = Seats::hand($state['turn']);
        $id = $game->table->select($value, $zone);
        $state['trick'][$state['turn']] = $id;
        $game->table->move($id, $zone, 'trick');
        if ($state['contract'] === 'misere' && $game->setup->options['misere-open']) {
            $state['open'] = true;
        }
        $ids = Seats::ids($game->setup);
        $order = PreferansSeats::order($ids, $state['dealer'], $state['contract'], $state['log']);
        if (count($state['trick']) < count($order)) {
            $state['turn'] = $order[count($state['trick'])];
            $this->actor();

            return;
        }
        $cards = array_map($game->table->code(...), $state['trick']);
        $winner = Tricks::winner($cards, $this->forced(), Contracts::trump($state['contract']));
        $state['log'][] = ['cards' => $cards, 'winner' => $winner];
        ++$state['tricks'][$winner];
        $game->table->moveAll('trick', 'won-' . $winner);
        $state['trick'] = [];
        if (count($state['log']) === 10) {
            $this->finish('played');

            return;
        }
        $this->lead();
    }

    public function finish(string $resolution): void
    {
        $game = $this->game;
        $state = &$game->state;
        $record = PreferansRecord::current($game, $resolution);
        $state['ledger'] = PreferansScore::apply($state['ledger'], $record, Seats::ids($game->setup), $game->setup->options, $state['leningrad']);
        $state['history'][] = $record;
        $state['phase'] = $state['hand'] === $game->setup->options['hands'] || array_sum($state['ledger']['pool']) >= count($game->setup->players) * $game->setup->options['pool'] ? 'finished' : 'between';
    }

    public function auction(): array
    {
        $game = $this->game;
        $bidders = PreferansSeats::bidders(Seats::ids($game->setup), $game->state['dealer']);

        return Auction::read($game->state['bids'], $bidders, $bidders[0], $this->minimum());
    }

    public function minimum(): int
    {
        $game = $this->game;
        return $game->state['auction_min'];
    }

    public function defenders(): array
    {
        $game = $this->game;
        $bidders = PreferansSeats::bidders(Seats::ids($game->setup), $game->state['dealer']);

        return array_slice(Seats::after($bidders, $game->state['declarer']), 0, -1);
    }

    public function whisters(): array
    {
        $game = $this->game;
        return $game->state['declarer'] === '' ? [] : array_values(array_filter([...$this->defenders(), ...(count($game->setup->players) === 4 ? [$game->state['dealer']] : [])], static fn (string $id): bool => $game->state['whists'][$id] === 'whist'));
    }

    public function forced(): string
    {
        $game = $this->game;
        return count($game->setup->players) !== 2 && $game->state['contract'] === 'raspasy' && count($game->state['log']) < 2
            ? Cards::suit($game->state['kitty'][count($game->state['log'])]) : '';
    }

    private function lead(): void
    {
        $game = $this->game;
        $state = &$game->state;
        $ids = Seats::ids($game->setup);
        $order = PreferansSeats::order($ids, $state['dealer'], $state['contract'], $state['log']);
        if (count($order) === 4) {
            $card = $game->table->ids('kitty')[0];
            $state['trick'][$state['dealer']] = $card;
            $game->table->move($card, 'kitty', 'trick');
        }
        $state['turn'] = $order[count($state['trick'])];
        $this->actor();
    }

    private function actor(): void
    {
        $game = $this->game;
        $game->state['actor'] = PreferansSeats::actor(Seats::ids($game->setup), $game->state);
    }
}
