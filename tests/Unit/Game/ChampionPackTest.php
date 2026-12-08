<?php

use App\Game\Cards\CardRegistry;
use App\Game\Cards\CardTarget;
use App\Game\Engine\GameMatch;
use App\Game\Hex\Hex;
use App\Game\Rules\RuleSet;
use Random\Engine\Mt19937;
use Random\Randomizer;

it('builds a legal 60-card deck for every Champion with every Coach and Sponsor', function () {
    $r = CardRegistry::default();
    foreach ($r->componentIds('champions') as $champion) {
        foreach ($r->componentIds('coaches') as $coach) {
            foreach ($r->componentIds('sponsors') as $sponsor) {
                expect($r->buildDeck($champion, $coach, $sponsor)->total())->toBe(60);
            }
        }
    }
});

it('gives each Champion the stats the design guide lists', function (string $id, int $health, int $speed, int $range) {
    $s = CardRegistry::default()->championStats($id);
    expect([$s->health, $s->speed, $s->range])->toBe([$health, $speed, $range]);
})->with([['warden', 14, 2, 1], ['marksman', 11, 3, 2], ['shade', 10, 3, 1]]);

it('starts a match where each seat plays its own Champion', function () {
    $r = CardRegistry::default();
    [$m] = GameMatch::start(
        RuleSet::default(['terrain' => false]), [1, 2], [1 => $r->championStats('marksman'), 2 => $r->championStats('shade')],
        [1 => $r->buildDeck('marksman', 'saboteur', 'ironclad-industries'), 2 => $r->buildDeck('shade', 'commander', 'ironclad-industries')],
        $r, new Randomizer(new Mt19937(5)),
    );
    expect($m->players[1]->health)->toBe(11)->and($m->players[2]->health)->toBe(10)
        ->and($m->remainingMovement(1))->toBe(3)->and(count($m->players[2]->deck->hand))->toBe(5);
});

describe('the new cards', function () {
    it('reaches an enemy 3 hexes away with Aimed Shot, but not 4', function () {
        $m = rtable([1 => ['aimed-shot'], 2 => []]);
        $m->players[1]->hex = new Hex(0, 0);
        $m->players[2]->hex = new Hex(3, 0);
        expect($m->cardOptions(1, 1)['players'])->toBe([2]);
        $m->players[2]->hex = new Hex(3, -1);
        expect($m->cardOptions(1, 1)['players'])->toBe([2]);   // distance 3 as well
        $m->players[1]->hex = new Hex(-1, 0);
        expect($m->cardOptions(1, 1)['players'])->toBe([]);     // distance 4
    });

    it('hits for 4 when uncontested, and cannot be fired through a mountain', function () {
        $m = rtable([1 => ['aimed-shot'], 2 => []], terrain: true);
        $m->players[1]->hex = new Hex(2, 0);
        $m->players[2]->hex = new Hex(0, 2);                    // the mountain at 1,1 is in the way
        expect($m->cardOptions(1, 1)['players'])->toBe([]);
        $m->players[2]->hex = new Hex(1, 0);
        $m->playCard(1, 1, new CardTarget(player: 2));
        $m->passReaction(2);
        expect($m->pending)->toBeNull()->and($m->players[2]->health)->toBe(10);
    });

    it('Snap Shot is a plain 3 damage at range 2, never a struggle', function () {
        $m = rtable([1 => ['snap-shot'], 2 => []]);
        $m->players[1]->hex = new Hex(0, 0);
        $m->players[2]->hex = new Hex(2, 0);
        $m->playCard(1, 1, new CardTarget(player: 2));
        $m->passReaction(2);
        expect($m->pending)->toBeNull()->and($m->players[2]->health)->toBe(11);
    });

    it('Backstab only reaches an adjacent enemy', function () {
        $m = rtable([1 => ['backstab'], 2 => []]);
        $m->players[1]->hex = new Hex(0, 0);
        $m->players[2]->hex = new Hex(2, 0);
        expect($m->cardOptions(1, 1)['players'])->toBe([]);
        $m->players[2]->hex = new Hex(1, 0);
        expect($m->cardOptions(1, 1)['players'])->toBe([2]);
    });

    it('Backstab deals 3 if left alone, and 4 plus a card if the target contests and loses', function () {
        $m = rtable([1 => ['backstab'], 2 => []]);
        $m->players[2]->hex = new Hex(1, 0);
        $m->players[1]->hex = new Hex(0, 0);
        $m->playCard(1, 1, new CardTarget(player: 2));
        $m->passReaction(2);
        expect($m->players[2]->health)->toBe(11);

        $m = rtable([1 => ['backstab'], 2 => []]);
        $m->players[2]->hex = new Hex(1, 0);
        $m->players[1]->hex = new Hex(0, 0);
        $m->playCard(1, 1, new CardTarget(player: 2));
        $before = count($m->players[1]->deck->hand);
        $m->contest(2, 1);
        $m->bid(1, 2);
        $m->concede(2);
        expect($m->players[2]->health)->toBe(10)                  // 3 + 1 for winning
            ->and(count($m->players[1]->deck->hand))->toBe($before + 1);
    });

    it('Sprint adds 2 movement for this turn only', function () {
        $m = rtable([1 => ['sprint'], 2 => []]);
        $m->playCard(1, 1);
        expect($m->bonusMovement)->toBe(2);
    });

    it('Scorched Earth neutralises every tile around the target, and only those', function () {
        $m = rtable([1 => ['scorch'], 2 => []]);
        $m->players[1]->hex = new Hex(0, 0);
        $centre = new Hex(2, 0);
        foreach (array_merge([$centre], $centre->neighbors()) as $h) {
            $m->board->claim($h, 2);
        }
        $m->playCard(1, 1, new CardTarget(hex: $centre));
        foreach ($centre->neighbors() as $h) {
            expect($m->board->ownerOf($h))->toBeNull();
        }
        expect($m->board->ownerOf($centre))->toBe(2);          // the centre itself is left alone
    });
});
