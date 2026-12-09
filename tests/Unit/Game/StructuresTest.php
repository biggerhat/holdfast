<?php

use App\Game\Cards\CardRegistry;
use App\Game\Cards\Deck;
use App\Game\Engine\GameMatch;
use App\Game\Engine\RuleViolation;
use App\Game\Hex\Hex;
use App\Game\Rules\RuleSet;
use Random\Engine\Mt19937;
use Random\Randomizer;

function buildTable(): GameMatch
{
    $r = CardRegistry::default();
    $deck = Deck::fromDefinitions(array_fill(0, 20, 'plan-ahead'));
    [$m] = GameMatch::start(RuleSet::default(['startingHand' => 0, 'terrain' => false]), [1, 2], [1 => $r->championStats('marksman'), 2 => $r->championStats('revenant')], [1 => $deck, 2 => Deck::fromDefinitions(array_fill(0, 20, 'plan-ahead'))], $r, new Randomizer(new Mt19937(1)));
    $m->gainEnergy(1, 10);
    $m->players[1]->hex = new Hex(0, 0);
    $m->players[2]->hex = new Hex(2, 0);
    $m->board->claim(new Hex(0, 1), 1);

    return $m;
}

it('builds a tower on your own tile for Energy, once a turn, and the tower adds range', function () {
    $m = buildTable();
    $e = $m->players[1]->energy;
    $range = $m->rangeOf(1);
    $m->buildStructure(1, 'tower', new Hex(0, 1));
    expect($m->players[1]->energy)->toBe($e - 2)->and($m->rangeOf(1))->toBe($range + 1);
    expect(fn () => $m->buildStructure(1, 'depot', new Hex(0, 0)))->toThrow(RuleViolation::class);
});

it('refuses tiles you do not own, and stops counting a structure when the tile is lost', function () {
    $m = buildTable();
    expect(fn () => $m->buildStructure(1, 'tower', new Hex(1, 1)))->toThrow(RuleViolation::class);
    $m->buildStructure(1, 'tower', new Hex(0, 1));
    $m->board->flip(new Hex(0, 1), 2);
    expect($m->board->structures())->toBe([]);
});

it('puts a barricade wall on the chosen edge', function () {
    $m = buildTable();
    $m->buildStructure(1, 'barricade', new Hex(0, 1), new Hex(1, 1));
    expect($m->board->hasWall(new Hex(0, 1), new Hex(1, 1)))->toBeTrue();
});

it('saves and restores structures with the match', function () {
    $m = buildTable();
    $m->buildStructure(1, 'depot', new Hex(0, 1));
    $copy = GameMatch::fromArray(json_decode(json_encode($m->toArray()), true), CardRegistry::default());
    expect($copy->board->structureAt(new Hex(0, 1)))->toBe(['owner' => 1, 'kind' => 'depot'])->and($copy->builtThisTurn)->toBeTrue();
});

it('lets the new owner capture or dismantle a structure for what it cost', function () {
    $m = buildTable();
    $m->buildStructure(1, 'tower', new Hex(0, 1));
    $m->board->flip(new Hex(0, 1), 2);
    expect($m->board->structures())->toBe([])->and($m->board->structureStanding(new Hex(0, 1))['owner'])->toBe(1);
    $m->gainEnergy(2, 10);
    $m->players[2]->hex = new Hex(2, 0);
    // it is player 1's turn: make it player 2's
    $m->activeIndex = array_search(2, $m->order, true);
    $m->builtThisTurn = false;
    expect(fn () => $m->buildStructure(2, 'depot', new Hex(0, 1)))->toThrow(RuleViolation::class);
    $e = $m->players[2]->energy;
    $m->takeStructure(2, new Hex(0, 1), 'capture');
    expect($m->players[2]->energy)->toBe($e - 2)->and($m->board->structureAt(new Hex(0, 1)))->toBe(['owner' => 2, 'kind' => 'tower']);
});

it('dismantling removes the structure', function () {
    $m = buildTable();
    $m->buildStructure(1, 'depot', new Hex(0, 1));
    $m->board->flip(new Hex(0, 1), 2);
    $m->gainEnergy(2, 10);
    $m->activeIndex = array_search(2, $m->order, true);
    $m->builtThisTurn = false;
    $m->takeStructure(2, new Hex(0, 1), 'dismantle');
    expect($m->board->structureStanding(new Hex(0, 1)))->toBeNull();
});
