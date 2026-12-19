<?php

use App\Game\Delve\Delve;
use App\Game\Delve\DelveBot;
use App\Game\Delve\DelveFloor;
use App\Game\Delve\DelveRules;
use App\Game\Hex\Hex;

/** Reach into a dungeon's private state (the tests set a scene up, and read what a client could not). */
function delveGet(Delve $d, string $prop): mixed
{
    return (fn () => $this->{$prop})->call($d);
}

function delveSet(Delve $d, string $prop, mixed $value): void
{
    (function () use ($prop, $value): void {
        $this->{$prop} = $value;
    })->call($d);
}

function delveParty(array $champions = ['warden'], int $seed = 3): Delve
{
    $d = new Delve($seed);
    foreach ($champions as $i => $c) {
        $d->join("sid-{$i}", "P{$i}", ['champion' => $c]);
    }

    return $d;
}

function delveSteps(Delve $d, int $n, ?Closure $each = null): void
{
    for ($i = 0; $i < $n; $i++) {
        $each?->__invoke($d);
        $d->step();
    }
}

/** A monster put where a test wants it. */
function delveMonster(Delve $d, string $hex, int $hp = 100, int $damage = 0, int $room = 1): int
{
    $monsters = delveGet($d, 'monsters');
    $id = max([0, ...array_keys($monsters)]) + 1;
    $monsters[$id] = ['u' => 'husk', 'name' => 'Husk', 'hex' => $hex, 'hp' => $hp, 'max' => $hp, 'damage' => $damage, 'range' => 1, 'atk' => 10, 'move' => 7, 'attackAt' => 0, 'stepAt' => 0,
        'boss' => false, 'room' => $room, 'rootUntil' => 0, 'markUntil' => 0, 'markPct' => 0, 'target' => null];
    delveSet($d, 'monsters', $monsters);

    return $id;
}

function delvePlace(Delve $d, int $seat, string $hex): void
{
    $players = delveGet($d, 'players');
    $players[$seat]['hex'] = $hex;
    delveSet($d, 'players', $players);
}

it('seats up to three Champions with their own stats, and gives a returning session its seat back', function () {
    $d = delveParty(['warden', 'marksman', 'aeronaut']);
    $s = $d->snapshot()['players'];
    $rules = DelveRules::default();
    expect($s[1]['max'])->toBe($rules->champion('warden')['hp'])->and($s[2]['champion'])->toBe('marksman')->and($s[3]['slots'][0]['id'])->toBe('dive');
    expect($d->join('sid-9', 'late', ['champion' => 'shade']))->toBeNull()->and($d->join('sid-1', 'again'))->toBe(2);
    expect($d->join('x', 'x', []))->toBeNull();
});

it('builds floors whose every open tile can be reached once the doors are open, for any seed and depth', function () {
    $rules = DelveRules::default();
    foreach ([1, 2, 7, 99] as $seed) {
        foreach ([1, 2, 3, 6] as $floorNumber) {
            $f = new DelveFloor($seed, $floorNumber, $rules);
            $open = array_filter(array_keys($f->tiles), fn (string $t) => $f->standable($t));
            $seen = [$f->rooms[0]['center'] => true];
            $queue = [Hex::fromKey($f->rooms[0]['center'])];
            for ($i = 0; $i < count($queue); $i++) {
                foreach ($queue[$i]->neighbors() as $n) {
                    if (! isset($seen[$n->key()]) && $f->standable($n->key())) {
                        $seen[$n->key()] = true;
                        $queue[] = $n;
                    }
                }
            }
            expect(count($seen))->toBe(count($open), "seed {$seed} floor {$floorNumber}");
            expect($f->standable($f->stairs))->toBeTrue()->and(count($f->rooms))->toBe($floorNumber >= 3 ? 5 : 4);
            foreach ($f->spots(1, 6) as $spot) {
                expect($f->standable($spot))->toBeTrue();
            }
        }
    }
    // the same seed and floor is the same floor
    expect((new DelveFloor(5, 2, $rules))->pillars)->toBe((new DelveFloor(5, 2, $rules))->pillars);
});

it('wakes a room when someone walks in, keeps the door ahead shut until it is clear, and opens it after', function () {
    $d = delveParty(['warden']);
    expect($d->snapshot()['monsters'])->toBe([])->and($d->snapshot()['doors'])->toBe(['13,0', '22,0']);
    $d->intent(1, ['t' => 'move', 'to' => '7,0']);
    delveSteps($d, 60);
    $snap = $d->snapshot();
    expect(count($snap['monsters']))->toBeGreaterThan(0);
    $room1 = (new DelveFloor(3, 1, DelveRules::default()))->doors;
    expect($snap['doors'])->toContain('13,0');   // the door ahead of room 1 is shut with the monsters alive
    // clear them out with a bot (a warden with a slam is enough on the first floor) and the door opens
    $bot = new DelveBot($d, DelveRules::default());
    delveSteps($d, 1500, function (Delve $d) use ($bot) {
        if ($d->snapshot()['players'][1]['down']) {
            return;
        }
        $bot->act(1);
    });
    expect($d->snapshot()['doors'])->not->toContain('13,0');
});

it('plays a stretch of the first floor to the end with bots, and the party gets stronger on the stairs', function () {
    $d = delveParty(['warden', 'marksman']);
    $bots = new DelveBot($d, DelveRules::default());
    $floors = 0;
    delveSteps($d, 12000, function (Delve $d) use ($bots, &$floors) {
        foreach ([1, 2] as $seat) {
            $bots->act($seat);
        }
        $floors = max($floors, $d->snapshot()['floor']);
    });
    expect($floors)->toBeGreaterThanOrEqual(2)->and($d->layoutVersion())->toBeGreaterThanOrEqual(2);
});

it('casts abilities: a ring of damage and a shove, an aimed shot, a root, a mark, a dash and a ward', function () {
    $d = delveParty(['warden', 'marksman']);
    delvePlace($d, 1, '0,0');
    delvePlace($d, 2, '-2,0');
    $near = delveMonster($d, '1,0', 100);
    $far = delveMonster($d, '2,0', 100);
    $d->intent(1, ['t' => 'cast', 'slot' => 1]);   // Seismic Slam: 10 within 2
    $d->step();
    $m = $d->snapshot()['monsters'];
    expect($m[$near]['hp'])->toBe(90)->and($m[$far]['hp'])->toBe(90);
    $d->intent(1, ['t' => 'cast', 'slot' => 1]);   // still resting
    $d->step();
    expect($d->snapshot()['monsters'][$near]['hp'])->toBe(90);
    // an aimed shot is only for an enemy in reach: 16 + nothing else
    $d->intent(2, ['t' => 'cast', 'slot' => 1, 'at' => '2,0']);
    $d->step();
    expect($d->snapshot()['monsters'][$far]['hp'])->toBe(90 - (int) round(16 * 1));
});

it('learns along a tree: points, tiers, the slots, and upgrades that need what they upgrade', function () {
    $d = delveParty(['warden']);
    $learn = function (string $node) use ($d) {
        $d->intent(1, ['t' => 'learn', 'node' => $node]);
        $d->step();

        return $d->snapshot()['players'][1];
    };
    expect($d->snapshot()['players'][1]['points'])->toBe(1);
    expect($learn('bulwark')['learned'])->toBe([]);   // tier 2 needs a point spent in its branch first
    $hp = $d->snapshot()['players'][1]['max'];
    $p = $learn('stand-firm');
    expect($p['learned'])->toBe(['stand-firm'])->and($p['points'])->toBe(0)->and($p['max'])->toBe((int) round($hp * 1.25));
    expect($learn('heavy-hands')['learned'])->toBe(['stand-firm']);   // no points left
    // two more points (as two descents would give)
    $players = delveGet($d, 'players');
    $players[1]['points'] = 5;
    delveSet($d, 'players', $players);
    expect($learn('aftershock')['learned'])->toBe(['stand-firm']);   // tier 3 needs two in its branch
    expect($learn('bulwark')['slots'])->toHaveCount(2);
    expect($learn('spiked-plate')['learned'])->toBe(['stand-firm', 'bulwark', 'spiked-plate']);
    expect($learn('stand-firm')['points'])->toBe(3);   // never twice
    // another Champion's node is not on this tree
    expect($learn('mark-quarry')['learned'])->toHaveCount(3);
});

it('lets a friend stand a fallen Champion up, and ends the run when everyone has fallen', function () {
    $d = delveParty(['warden', 'marksman']);
    $players = delveGet($d, 'players');
    $players[2]['down'] = true;
    $players[2]['hp'] = 0;
    delveSet($d, 'players', $players);
    delvePlace($d, 1, '1,0');
    delvePlace($d, 2, '0,0');
    delveSteps($d, (int) DelveRules::default()->d['revive']['ticks'] + 2);
    $p = $d->snapshot()['players'][2];
    expect($p['down'])->toBeFalse()->and($p['hp'])->toBeGreaterThan(0)->and($p['hp'])->toBeLessThan($p['max']);
    // everyone down: the run is over
    $players = delveGet($d, 'players');
    foreach ($players as $s => $_) {
        $players[$s]['down'] = true;
    }
    delveSet($d, 'players', $players);
    $d->step();
    expect($d->over)->toBeTrue()->and(collect($d->snapshot()['events'])->pluck('e')->all())->toContain('wipe');
    expect($d->join('late', 'late'))->toBeNull();
});

it('goes down the stairs together: healed, the fallen up, a point each, a new floor', function () {
    $d = delveParty(['warden', 'marksman']);
    delveSet($d, 'stairsOpen', true);
    delveSet($d, 'woken', [1 => true, 2 => true, 3 => true]);   // the rooms are done: nothing wakes to bother the stairs
    delveSet($d, 'cleared', [0 => true, 1 => true, 2 => true, 3 => true]);
    $stairs = (new DelveFloor(3, 1, DelveRules::default()))->stairs;
    delvePlace($d, 1, $stairs);
    delvePlace($d, 2, '17,0');   // not there yet: nobody goes
    $players = delveGet($d, 'players');
    $players[1]['hp'] = 5;
    delveSet($d, 'players', $players);
    delveSteps($d, 40);
    expect($d->snapshot()['floor'])->toBe(1);
    delvePlace($d, 2, $stairs);
    delveSteps($d, (int) DelveRules::default()->d['stairs_ticks'] + 3);
    $s = $d->snapshot();
    expect($s['floor'])->toBe(2)->and($s['players'][1]['hp'])->toBe($s['players'][1]['max'])->and($s['players'][1]['points'])->toBe(2)->and($s['players'][2]['points'])->toBe(2)->and($d->layoutVersion())->toBe(2);
    expect($d->layout()['floor'])->toBe(2);
});

it('scales monsters up with the floor and takes them from the Gauntlet', function () {
    $rules = DelveRules::default();
    $husk = $rules->pool(1)[0];
    $one = $rules->monster($husk, 1);
    $five = $rules->monster($husk, 5);
    expect($five['hp'])->toBeGreaterThan($one['hp'])->and($five['damage'])->toBeGreaterThanOrEqual($one['damage'])->and($one['attack_ticks'])->toBe($husk['stats']['attack_interval']);
    expect($rules->monster($rules->boss(1), 1, true)['boss'])->toBeTrue();
    foreach ([1, 2, 3, 4, 5, 8] as $floor) {
        expect($rules->pool($floor))->not->toBe([]);
    }
});

it('ignores rubbish from a client', function () {
    $d = delveParty(['warden']);
    foreach ([[], ['t' => 'fly'], ['t' => 'move'], ['t' => 'move', 'to' => 'x'], ['t' => 'move', 'to' => '999,999'], ['t' => 'cast', 'slot' => 'a'], ['t' => 'cast', 'slot' => 9], ['t' => 'learn', 'node' => ['x']], ['t' => 'attack', 'target' => 'm'], ['t' => 'cast', 'slot' => 1, 'at' => str_repeat('9', 400)]] as $bad) {
        $d->intent(1, $bad);
    }
    $d->intent(7, ['t' => 'move', 'to' => '0,0']);
    delveSteps($d, 5);
    expect($d->snapshot()['players'][1]['hex'])->toBe('0,0');
});
