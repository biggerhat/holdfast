<?php

use App\Game\Engine\GameMatch;
use App\Game\Rules\Defeat;
use App\Game\Rules\RuleSet;

it('defaults to the guide baseline', function () {
    $r = RuleSet::default();
    expect($r->startingHand)->toBe(5)->and($r->maxHandSize)->toBe(5)
        ->and($r->startingEnergy)->toBe(3)->and($r->energyPerTurn)->toBe(3)->and($r->pitchesPerTurn)->toBe(1)->and($r->energyCap)->toBe(6)
        ->and($r->defeat)->toBe(Defeat::RespawnOrEliminate);
});

it('scales the board with player count', function (int $players, int $radius) {
    expect(RuleSet::default()->boardRadiusFor($players))->toBe($radius);
})->with([[2, 3], [3, 4], [4, 4], [5, 5], [6, 5]]);

it('rejects unsupported player counts', fn () => RuleSet::default()->boardRadiusFor(7))->throws(InvalidArgumentException::class);

it('computes tiles to win: 51% of 61 is 32 by ceiling', function () {
    $r = RuleSet::default();
    expect($r->tilesToWin(37))->toBe(19)->and($r->tilesToWin(61))->toBe(32)->and($r->tilesToWin(91))->toBe(47);
});

it('accepts overrides, including the defeat mode by name', function () {
    $r = RuleSet::default(['energyPerTurn' => 3, 'defeat' => 'permanent']);
    expect($r->energyPerTurn)->toBe(3)->and($r->defeat)->toBe(Defeat::Permanent)->and($r->energyCap)->toBe(6);
});

it('rounds respawn health up', function () {
    $r = RuleSet::default();
    expect($r->respawnHealth(14))->toBe(7)->and($r->respawnHealth(9))->toBe(5)->and($r->respawnHealth(11))->toBe(6);
});

it('gives every seat after the first extra starting tiles beside its start, nearest the centre', function () {
    [$m] = GameMatch::start(RuleSet::default(['terrain' => false]), [1, 2]);
    $first = count($m->board->ownedBy(1));
    $second = count($m->board->ownedBy(2));
    expect($first)->toBe(1)->and($second)->toBe(3);
    foreach ($m->board->ownedBy(2) as $h) {
        expect($h->distanceTo($m->players[2]->hex))->toBeLessThanOrEqual(1);
    }
    [$off] = GameMatch::start(RuleSet::default(['terrain' => false, 'lateSeatTiles' => 0]), [1, 2]);
    expect(count($off->board->ownedBy(2)))->toBe(1);
});

it('with free movement a Champion walks in pieces around its cards, spending one Speed pool', function () {
    [$m] = GameMatch::start(RuleSet::default(['freeMovement' => true]), [1, 2]);
    $me = $m->activePlayerId();
    expect($m->phase->value)->toBe('play');
    $speed = $m->remainingMovement($me);
    $first = collect($m->reachableHexes($me))->first(fn ($h) => $h->distanceTo($m->players[$me]->hex) === 1);
    $m->move($me, [$first]);
    expect($m->remainingMovement($me))->toBeLessThan($speed)->and($m->phase->value)->toBe('play');
    $next = collect($m->reachableHexes($me))->first(fn ($h) => $h->distanceTo($m->players[$me]->hex) === 1);
    $m->move($me, [$next]);
    expect($m->remainingMovement($me))->toBeLessThan($speed - 1 + 1);
});

it('without free movement the Play phase gives no walking', function () {
    [$m] = GameMatch::start(RuleSet::default(['freeMovement' => false]), [1, 2]);
    $me = $m->activePlayerId();
    $m->endMovePhase($me);
    expect($m->reachableHexes($me))->toBe([]);
});

it('can take Energy off the first seat only', function () {
    [$m] = GameMatch::start(RuleSet::default(['firstSeatEnergyPenalty' => 2]), [1, 2]);
    expect($m->players[$m->activePlayerId()]->energy)->toBe(RuleSet::default()->startingEnergy - 2);
});
