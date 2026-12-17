<?php

use App\Game\Engine\GameMatch;
use App\Game\Engine\Phase;
use App\Game\Engine\RuleViolation;
use App\Game\Hex\Hex;
use App\Game\Rules\RuleSet;

function fight(array $rules = []): GameMatch
{
    [$m] = GameMatch::start(RuleSet::default(['terrain' => false, 'lateSeatTiles' => 0, 'respawnNeedsTiles' => false, ...$rules]), [1, 2]);

    return $m;
}

it('applies damage without defeating', function () {
    $m = fight();
    $events = $m->dealDamage(2, 3, source: 1);
    expect($m->players[2]->health)->toBe(11)->and($events)->toHaveCount(1)->and($m->players[2]->isAlive())->toBeTrue();
});

it('defeats a Champion: removed from the board, its tile taken by the killer, a respawn due', function () {
    $m = fight();
    $m->board->claim(new Hex(-2, 0), 2);
    $m->players[2]->hex = new Hex(-2, 0);
    $events = $m->dealDamage(2, 99, source: 1);
    expect($m->players[2]->hex)->toBeNull()->and($m->players[2]->isDefeated())->toBeTrue()
        ->and($m->board->ownerOf(new Hex(-2, 0)))->toBe(1)
        ->and(array_map(fn ($e) => $e->type, $events))->toBe(['damage_dealt', 'champion_defeated']);
});

it('makes the defeated player respawn first thing on their turn at half Health, then move only a little', function () {
    $m = fight();
    $m->board->claim(new Hex(-2, 0), 2);
    $m->dealDamage(2, 99, source: 1); // falls on its start tile (-3,0), which goes neutral
    expect($m->board->countOwnedBy(2))->toBe(1); // still owns (-2,0)
    $m->endTurn(1);
    expect($m->phase)->toBe(Phase::Respawn)
        ->and(fn () => $m->move(2, [new Hex(-2, 0)]))->toThrow(RuleViolation::class, 'respawn phase')
        ->and(fn () => $m->endTurn(2))->toThrow(RuleViolation::class, 'Place your Champion');
    expect(fn () => $m->respawn(2, new Hex(0, 0)))->toThrow(RuleViolation::class, 'tile you own');

    $events = $m->respawn(2, new Hex(-2, 0));
    expect($m->players[2]->hex->key())->toBe('-2,0')
        ->and($m->players[2]->health)->toBe(7) // 14 / 2
        ->and($m->phase)->toBe(Phase::Play)
        ->and($m->remainingMovement(2))->toBe((int) ceil($m->speedOf(2) / 2));   // back on its feet, not at a run
    $m->endTurn(2);
    expect($m->phase)->toBe(Phase::Play); // back to normal next turn (player 1)
});

it('can let a Champion move at full speed on the turn it returns', function () {
    $m = fight(['respawnSpeedPct' => 100]);
    $m->board->claim(new Hex(-2, 0), 2);
    $m->dealDamage(2, 99, source: 1);
    $m->endTurn(1);
    $m->respawn(2, new Hex(-2, 0));
    expect($m->phase)->toBe(Phase::Play)->and($m->remainingMovement(2))->toBe($m->speedOf(2));
});

it('does not let a Champion respawn onto an occupied tile', function () {
    $m = fight();
    $m->board->claim(new Hex(-2, 0), 2);
    $m->dealDamage(2, 99, source: 1);
    $m->players[1]->hex = new Hex(-2, 0);
    $m->endTurn(1);
    expect(fn () => $m->respawn(2, new Hex(-2, 0)))->toThrow(RuleViolation::class);
});

it('eliminates a defeated player who owns no tiles, and the survivor wins at end of turn', function () {
    $m = fight();
    $events = $m->dealDamage(2, 99, source: 1); // owns only the tile it died on
    expect(array_map(fn ($e) => $e->type, $events))->toBe(['damage_dealt', 'champion_defeated', 'player_eliminated'])
        ->and($m->players[2]->eliminated)->toBeTrue()
        ->and($m->winner)->toBeNull(); // victory is checked at a consistent point: end of turn
    $m->endTurn(1);
    expect($m->winner)->toBe(1);
});

it('lets the killer take the tile', function () {
    $m = fight();
    $m->board->claim(new Hex(-2, 0), 2);
    $m->players[2]->hex = new Hex(-2, 0);
    $m->dealDamage(2, 99, source: 1, killerTakesTile: true);
    expect($m->board->ownerOf(new Hex(-2, 0)))->toBe(1);
});

it('ends the turn of an active player who eliminates themselves', function () {
    [$m] = GameMatch::start(RuleSet::default(['lateSeatTiles' => 0, 'respawnNeedsTiles' => false]), [1, 2, 3]);
    $events = $m->dealDamage(1, 99); // environmental, on its only tile
    expect($m->players[1]->eliminated)->toBeTrue()
        ->and($m->activePlayerId())->toBe(2)
        ->and(array_map(fn ($e) => $e->type, $events))->toContain('turn_ended', 'turn_started');
});

it('skips eliminated players in turn order', function () {
    [$m] = GameMatch::start(RuleSet::default(['lateSeatTiles' => 0, 'respawnNeedsTiles' => false]), [1, 2, 3]);
    $m->dealDamage(2, 99);
    $m->endTurn(1);
    expect($m->activePlayerId())->toBe(3);
    $m->endTurn(3);
    expect($m->activePlayerId())->toBe(1)->and($m->round)->toBe(2);
});

it('respects the other defeat modes', function () {
    $perm = fight(['defeat' => 'permanent']);
    $perm->board->claim(new Hex(-2, 0), 2);
    $perm->dealDamage(2, 99, source: 1);
    expect($perm->players[2]->eliminated)->toBeTrue();

    $resp = fight(['defeat' => 'respawn']);
    $resp->dealDamage(2, 99, source: 1); // owns nothing, still comes back
    $resp->endTurn(1);
    expect($resp->players[2]->eliminated)->toBeFalse()->and($resp->phase)->toBe(Phase::Respawn);
    $resp->respawn(2, new Hex(-3, 0)); // the start hex fallback
    expect($resp->players[2]->hex->key())->toBe('-3,0');
});

it('spends and caps Energy', function () {
    $m = fight();
    expect($m->gainEnergy(1, 10))->toBe(3)->and($m->players[1]->energy)->toBe(6);
    $m->spendEnergy(1, 3);
    expect($m->players[1]->energy)->toBe(3)->and(fn () => $m->spendEnergy(1, 6))->toThrow(RuleViolation::class, 'Energy');
});

it('makes coming back cost tiles of the player\'s choosing, more each time they fall', function () {
    $m = fight();
    foreach ([[-2, 0], [-2, 1], [-1, 1], [-1, 0]] as [$q, $r]) {
        $m->board->claim(new Hex($q, $r), 2);
    }
    $m->dealDamage(2, 99, source: 1); // first fall: one tile
    $m->endTurn(1);
    expect($m->respawnTileCost(2))->toBe(1)
        ->and(fn () => $m->respawn(2, new Hex(-2, 0)))->toThrow(RuleViolation::class, 'Choose 1')
        ->and(fn () => $m->respawn(2, new Hex(-2, 0), [new Hex(-2, 0)]))->toThrow(RuleViolation::class, 'other than the one')
        ->and(fn () => $m->respawn(2, new Hex(-2, 0), [new Hex(3, 0)]))->toThrow(RuleViolation::class, 'your own tiles')
        ->and(fn () => $m->respawn(2, new Hex(-2, 0), [new Hex(-1, 0), new Hex(-1, 1)]))->toThrow(RuleViolation::class, 'Choose 1');

    $events = $m->respawn(2, new Hex(-2, 0), [new Hex(-1, 0)]);
    expect($m->board->ownerOf(new Hex(-1, 0)))->toBeNull()->and($m->board->countOwnedBy(2))->toBe(3)
        ->and(rtypes($events))->toBe(['tile_changed', 'champion_respawned', 'phase_changed']);

    $m->endTurn(2);
    $m->board->claim(new Hex(-1, 0), 2);
    $m->board->claim(new Hex(0, 1), 2);
    $m->dealDamage(2, 99, source: 1); // second fall: two tiles
    $m->endTurn(1);
    expect($m->respawnTileCost(2))->toBe(2);
});

it('never takes the last tile, so a Champion can always come back', function () {
    $m = fight();
    $m->players[2]->deaths = 5;
    $m->board->claim(new Hex(-2, 0), 2);
    $m->dealDamage(2, 99, source: 1);
    expect($m->respawnTileCost(2))->toBe(0); // owns just (-2,0)
});

it('can turn the cost off', function () {
    $m = fight(['tilesLostPerDeath' => 0]);
    $m->board->claim(new Hex(-2, 0), 2);
    $m->board->claim(new Hex(-2, 1), 2);
    $m->dealDamage(2, 99, source: 1);
    expect($m->respawnTileCost(2))->toBe(0);
});

it('reports the Energy a player gains each turn, for the player panel', function () {
    $m = fight();
    expect($m->energyIncomeOf(1))->toBeGreaterThanOrEqual($m->rules->energyPerTurn);
});
