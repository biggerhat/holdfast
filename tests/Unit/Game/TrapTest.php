<?php

use App\Game\Board\Terrain;
use App\Game\Cards\CardRegistry;
use App\Game\Cards\CardTarget;
use App\Game\Engine\GameMatch;
use App\Game\Engine\Phase;
use App\Game\Engine\RuleViolation;
use App\Game\Hex\Hex;

/** Player 1 (Play phase) holds the cards; player 1 at 1,0 and player 2 at 3,-1 ready for a fresh Move phase when handed over. */
function trapTable(array $hand = ['snare']): GameMatch
{
    $m = rtable([1 => $hand, 2 => []]);
    $m->players[1]->hex = new Hex(1, 0);
    $m->players[2]->hex = new Hex(3, -1);

    return $m;
}

/** Hand the turn to player 2 and let them start a fresh Move phase. */
function toPlayer2(GameMatch $m): void
{
    $m->endTurn(1);
}

it('places a trap on an adjacent open tile, telling only its owner where', function () {
    $m = trapTable();
    $events = $m->playCard(1, 1, new CardTarget(hex: new Hex(0, 0)));
    expect(rtypes($events))->toBe(['trap_set', 'trap_placed']);
    [$public, $private] = $events;
    expect($public->isPublic())->toBeTrue()->and($public->data)->not->toHaveKey('hex')->and($public->data)->not->toHaveKey('card')
        ->and($private->isPublic())->toBeFalse()->and($private->only)->toBe(1)->and($private->data)->toMatchArray(['hex' => '0,0', 'kind' => 'snare'])
        ->and($m->board->trapAt(new Hex(0, 0)))->toBe(['owner' => 1, 'kind' => 'snare'])
        ->and($m->players[1]->energy)->toBe(5);   // 6 (the cap) - 1
});

it('rejects traps that are out of range, on occupied tiles, on mountains, or stacked', function () {
    $m = rtable([1 => ['snare', 'snare', 'snare', 'snare'], 2 => []], terrain: true);
    $m->players[1]->hex = new Hex(2, 0);
    $m->players[2]->hex = new Hex(2, 1);
    expect(fn () => $m->playCard(1, 1, new CardTarget(hex: new Hex(0, 0))))->toThrow(RuleViolation::class, 'out of range')
        ->and(fn () => $m->playCard(1, 1, new CardTarget(hex: new Hex(2, 1))))->toThrow(RuleViolation::class, 'open tile')
        ->and(fn () => $m->playCard(1, 1, new CardTarget(hex: new Hex(1, 1))))->toThrow(RuleViolation::class, 'open tile');   // mountain
    $m->playCard(1, 1, new CardTarget(hex: new Hex(3, 0)));
    expect(fn () => $m->playCard(1, 2, new CardTarget(hex: new Hex(3, 0))))->toThrow(RuleViolation::class, 'already a trap');
});

it('lists only legal tiles in the card options', function () {
    $m = trapTable();
    $hexes = $m->cardOptions(1, 1)['hexes'];
    expect($hexes)->toEqualCanonicalizing(array_map(fn ($h) => $h->key(), (new Hex(1, 0))->neighbors()));
});

it('stops an enemy that steps on a snare, and the snare is spent', function () {
    $m = trapTable();
    $m->playCard(1, 1, new CardTarget(hex: new Hex(2, 0)));
    toPlayer2($m);
    $events = $m->move(2, [new Hex(2, 0), new Hex(1, 1)]);
    expect($m->players[2]->hex->key())->toBe('2,0')->and($m->remainingMovement(2))->toBe(0)
        ->and(rtypes($events))->toBe(['champion_moved', 'tile_claimed', 'trap_triggered'])
        ->and($events[0]->data['path'])->toBe(['2,0'])
        ->and($events[2]->data)->toMatchArray(['hex' => '2,0', 'owner' => 1, 'kind' => 'snare', 'victim' => 2])
        ->and($m->board->trapAt(new Hex(2, 0)))->toBeNull()
        ->and($m->board->ownerOf(new Hex(1, 1)))->not->toBe(2);   // never reached it
});

it('hurts an enemy that steps on a mine and lets them carry on', function () {
    $m = trapTable(['static-mine']);
    $m->playCard(1, 1, new CardTarget(hex: new Hex(2, 0)));
    toPlayer2($m);
    $events = $m->move(2, [new Hex(2, 0), new Hex(1, 1)]);
    expect($m->players[2]->health)->toBe(11)->and($m->players[2]->hex->key())->toBe('1,1')
        ->and(rtypes($events))->toContain('trap_triggered', 'damage_dealt')
        ->and($m->board->trapAt(new Hex(2, 0)))->toBeNull();
});

it('never triggers on its own owner', function () {
    $m = trapTable();
    $m->playCard(1, 1, new CardTarget(hex: new Hex(0, 0)));
    $m->phase = Phase::Move;
    $m->moved = 0;
    $events = $m->move(1, [new Hex(0, 0)]);
    expect(rtypes($events))->not->toContain('trap_triggered')->and($m->board->trapAt(new Hex(0, 0)))->not->toBeNull();
});

it('can defeat a Champion, who is then not on the board', function () {
    $m = trapTable(['static-mine']);
    $m->playCard(1, 1, new CardTarget(hex: new Hex(2, 0)));
    $m->players[2]->health = 2;
    toPlayer2($m);
    $events = $m->move(2, [new Hex(2, 0), new Hex(1, 1)]);
    expect($m->players[2]->hex)->toBeNull()->and(rtypes($events))->toContain('champion_defeated')
        ->and($events[0]->data['path'])->toBe(['2,0']);
});

it('ends the turn of a Champion that a mine defeats, so it cannot play on without a body', function () {
    $m = trapTable(['static-mine']);
    $m->playCard(1, 1, new CardTarget(hex: new Hex(2, 0)));
    $m->players[2]->health = 2;
    toPlayer2($m);
    $events = $m->move(2, [new Hex(2, 0)]);
    expect(rtypes($events))->toContain('turn_ended')->and($m->activePlayerId())->toBe(1)
        ->and(fn () => $m->endMovePhase(2))->toThrow(RuleViolation::class);
});

it('does not give a trap away through failed moves or reachable hexes', function () {
    $m = trapTable();
    $m->playCard(1, 1, new CardTarget(hex: new Hex(2, 0)));
    toPlayer2($m);
    expect(array_map(fn ($h) => $h->key(), $m->reachableHexes(2)))->toContain('2,0');
});

it('survives saving and reloading, keeping traps private to the server state', function () {
    $m = trapTable();
    $m->playCard(1, 1, new CardTarget(hex: new Hex(0, 0)));
    $copy = GameMatch::fromArray(json_decode(json_encode($m->toArray()), true), CardRegistry::default());
    expect($copy->board->trapAt(new Hex(0, 0)))->toBe(['owner' => 1, 'kind' => 'snare'])
        ->and($copy->board->trapsOf(1))->toBe(['0,0' => 'snare'])->and($copy->board->trapsOf(2))->toBe([]);
});

it('validates trap card data', function (array $effect, string $why) {
    $card = ['id' => 't', 'name' => 'T', 'type' => 'item', 'subtype' => 'trap', 'cost' => 1, 'contest' => 'uncontested', 'target' => 'tile', 'range' => 1, 'effects' => [$effect]];
    expect(fn () => new CardRegistry([$card], []))->toThrow(InvalidArgumentException::class, $why);
})->with([
    'unknown kind' => [['type' => 'place_trap', 'kind' => 'laser'], 'unknown trap kind'],
    'no kind' => [['type' => 'place_trap'], 'unknown trap kind'],
]);

describe('Communications Array', function () {
    function arrayTable(): GameMatch
    {
        $m = rtable([1 => [], 2 => []], terrain: true);
        $m->board->placeTrap(new Hex(1, -1), 2, 'mine');     // near the array at 2,0
        $m->board->placeTrap(new Hex(-3, 0), 2, 'snare');    // far from it
        $m->board->placeTrap(new Hex(3, -1), 1, 'snare');    // player 1's own

        return $m;
    }

    it('sits on every corner lane, two hexes from the core', function () {
        $m = arrayTable();
        expect(array_map(fn ($h) => $h->key(), $m->board->tilesOf(Terrain::CommsArray)))
            ->toEqualCanonicalizing(['2,0', '0,2', '-2,2', '-2,0', '0,-2', '2,-2']);
    });

    it('shows nothing to someone who owns no array', function () {
        expect(arrayTable()->spottedTraps(1))->toBe([]);
    });

    it('shows its owner enemy traps within range, and only those', function () {
        $m = arrayTable();
        $m->board->claim(new Hex(2, 0), 1);
        expect($m->spottedTraps(1))->toBe(['1,-1' => 'mine'])      // not the far one, not their own
            ->and($m->spottedTraps(2))->toBe([]);                   // the trap's own side sees nothing new
    });

    it('takes the sight away when the array changes hands', function () {
        $m = arrayTable();
        $m->board->claim(new Hex(2, 0), 1);
        $m->board->flip(new Hex(2, 0), 2);
        expect($m->spottedTraps(1))->toBe([]);
    });

    it('follows the rule set radius', function () {
        $m = arrayTable();
        $m->board->claim(new Hex(2, 0), 1);
        $m2 = GameMatch::fromArray([...json_decode(json_encode($m->toArray()), true), 'rules' => [...$m->rules->toArray(), 'commsRadius' => 0]], CardRegistry::default());
        expect($m2->spottedTraps(1))->toBe([]);
    });
});
