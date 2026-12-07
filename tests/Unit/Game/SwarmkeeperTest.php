<?php

use App\Game\Cards\CardRegistry;
use App\Game\Cards\CardTarget;
use App\Game\Cards\Deck;
use App\Game\Engine\GameMatch;
use App\Game\Engine\RuleViolation;
use App\Game\Hex\Hex;
use App\Game\Rules\RuleSet;
use Random\Engine\Mt19937;
use Random\Randomizer;

/** Player 1 is a Swarmkeeper in the Play phase holding $hand; player 2 a Warden, with $theirs. */
function swarmTable(array $hand = [], array $theirs = [], bool $play = true): GameMatch
{
    $r = CardRegistry::default();
    $deck = fn (array $h) => Deck::fromDefinitions([...$h, ...array_fill(0, 20, 'plan-ahead')]);
    [$m] = GameMatch::start(RuleSet::default(['startingHand' => 0, 'terrain' => false]), [1, 2], [1 => $r->championStats('swarmkeeper'), 2 => $r->championStats('warden')], [1 => $deck($hand), 2 => $deck($theirs)], $r, new Randomizer(new Mt19937(1)));
    foreach ([1 => $hand, 2 => $theirs] as $id => $h) {
        $d = $m->players[$id]->deck;
        $d->hand = $h ? range(1, count($h)) : [];
        $d->draw = array_values(array_diff(array_keys($d->cards), $d->hand));
    }
    $m->gainEnergy(1, 10);
    $m->gainEnergy(2, 10);
    $m->players[1]->hex = new Hex(0, 0);
    $m->players[2]->hex = new Hex(3, 0);
    if ($play) {
        $m->endMovePhase(1);
    }

    return $m;
}

it('shares one movement budget between the Champion and the drones', function () {
    $m = swarmTable(play: false);                       // Speed 5
    $m->deployDrone(1, new Hex(1, 0));                  // 1
    $m->moveDrone(1, new Hex(1, 0), new Hex(2, 0));     // 1
    $m->move(1, [new Hex(0, 1), new Hex(-1, 1)]);       // 2
    expect($m->remainingMovement(1))->toBe(1)->and($m->players[1]->drones)->toBe(['2,0']);
    $m->deployDrone(1, new Hex(2, -1));
    expect(fn () => $m->deployDrone(1, new Hex(3, -1)))->toThrow(RuleViolation::class, 'no movement');
});

it('launches drones only from the Champion or another drone, until your item slots are full', function () {
    $m = swarmTable(play: false);
    expect(fn () => $m->deployDrone(1, new Hex(2, 0)))->toThrow(RuleViolation::class, 'launches from');
    $m->deployDrone(1, new Hex(1, 0));
    $m->deployDrone(1, new Hex(2, 0));                  // from the first drone
    $m->deployDrone(1, new Hex(0, 1));
    expect(count($m->players[1]->drones))->toBe(3)->and(fn () => $m->deployDrone(1, new Hex(-1, 1)))->toThrow(RuleViolation::class);
});

it('a drone holds its tile: nobody walks onto it, and it does not claim ground', function () {
    $m = swarmTable(play: false);
    $m->deployDrone(1, new Hex(1, 0));
    expect($m->board->ownerOf(new Hex(1, 0)))->toBeNull()
        ->and(fn () => $m->move(1, [new Hex(1, 0)]))->toThrow(RuleViolation::class, 'occupied')
        ->and(collect($m->reachableHexes(1))->map->key()->all())->not->toContain('1,0');
    $m->endMovePhase(1);
    $m->endTurn(1);
    $m->players[2]->hex = new Hex(2, 0);
    expect(fn () => $m->move(2, [new Hex(1, 0)]))->toThrow(RuleViolation::class, 'occupied');
});

it('any damaging card shoots a drone down, with no answer and no struggle', function () {
    $m = swarmTable([], ['energy-strike', 'brace']);
    $m->players[1]->drones = ['2,0'];
    $m->players[2]->hex = new Hex(3, 0);
    $m->endTurn(1);
    $m->players[1]->hex = new Hex(0, 0);
    $m->endMovePhase(2);
    $m->players[2]->hex = new Hex(1, 0);
    $events = $m->playCard(2, 1, new CardTarget(hex: new Hex(2, 0)));
    expect($m->pending)->toBeNull()->and($m->players[1]->drones)->toBe([])
        ->and(collect($events)->pluck('type')->all())->toContain('drone_destroyed');
    expect($m->players[1]->health)->toBe($m->players[1]->stats->health);   // the Champion was never touched
});

it('a card with no damage cannot be aimed at a drone, nor your own, nor one out of reach', function () {
    $m = swarmTable([], ['heckle', 'energy-strike']);
    $m->players[1]->drones = ['1,0', '3,2'];
    $m->endTurn(1);
    $m->endMovePhase(2);
    $m->players[2]->hex = new Hex(3, 0);
    $m->hasMoved = true;   // not dug in
    expect(fn () => $m->playCard(2, 1, new CardTarget(hex: new Hex(1, 0))))->toThrow(RuleViolation::class)
        ->and($m->cardOptions(2, 2)['drones'])->toBe([]);   // range 1: neither is next to the Warden
});

it('drone cards measure their range from any drone', function () {
    $m = swarmTable(['sting', 'sting']);
    $m->players[2]->hex = new Hex(3, 0);
    expect(fn () => $m->playCard(1, 1, new CardTarget(2)))->toThrow(RuleViolation::class, 'out of range');
    $m->players[1]->drones = ['2,0'];
    $hp = $m->players[2]->health;
    $m->playCard(1, 1, new CardTarget(2));
    $m->passReaction(2);
    expect($hp - $m->players[2]->health)->toBeGreaterThan(0);
});

it('sacrificing a drone: warp jump moves the Champion to it, kamikaze bursts around it', function () {
    $m = swarmTable(['warp-jump', 'kamikaze']);
    $m->players[1]->drones = ['2,0', '3,-1'];
    $m->players[2]->hex = new Hex(3, 0);                // beside both drones
    $hp = $m->players[2]->health;
    $m->playCard(1, 2, new CardTarget(hex: new Hex(3, -1)));   // kamikaze: the drone bursts
    expect($hp - $m->players[2]->health)->toBe(max(0, 3 - $m->armorOf(2)))->and($m->players[1]->drones)->toBe(['2,0'])->and($m->pending)->toBeNull();
    $m->playCard(1, 1, new CardTarget(hex: new Hex(2, 0)));    // warp jump
    expect($m->players[1]->hex->key())->toBe('2,0')->and($m->players[1]->drones)->toBe([])->and($m->board->ownerOf(new Hex(2, 0)))->toBe(1);
    expect(fn () => $m->playCard(1, 1, new CardTarget(hex: new Hex(0, 0))))->toThrow(RuleViolation::class);
});

it('area damage reaches drones: a drone next to the attacker is destroyed by Shockwave', function () {
    $m = swarmTable([], ['shockwave']);
    $m->players[1]->drones = ['3,-1'];
    $m->endTurn(1);
    $m->endMovePhase(2);
    $m->players[2]->hex = new Hex(3, 0);
    $m->playCard(2, 1);
    expect($m->players[1]->drones)->toBe([]);
});

it('survives a save and reload', function () {
    $m = swarmTable(play: false);
    $m->deployDrone(1, new Hex(1, 0));
    $copy = GameMatch::fromArray(json_decode(json_encode($m->toArray()), true), CardRegistry::default());
    expect($copy->players[1]->drones)->toBe(['1,0'])->and($copy->droneAt(new Hex(1, 0)))->toBe(1);
});

it('drones share item slots with equipment', function () {
    $m = swarmTable(['servo-boots'], play: false);
    $m->players[1]->equipment = [['instance' => 99, 'card' => 'servo-boots', 'charge' => 0], ['instance' => 98, 'card' => 'servo-boots', 'charge' => 0]];
    $m->deployDrone(1, new Hex(1, 0));
    expect($m->slotsUsed(1))->toBe(3)->and(fn () => $m->deployDrone(1, new Hex(0, 1)))->toThrow(RuleViolation::class, 'item slots');
    $m->destroyDrone(1, new Hex(1, 0));
    $m->players[1]->drones = ['1,0'];
    $m->players[1]->equipment = [];
    $m->deployDrone(1, new Hex(0, 1));
    expect(count($m->players[1]->drones))->toBe(2);
});
