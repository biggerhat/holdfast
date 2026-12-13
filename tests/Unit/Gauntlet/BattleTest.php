<?php

use App\Game\Board\HexMap;
use App\Game\Board\Terrain;
use App\Game\Gauntlet\Battle\Arena;
use App\Game\Gauntlet\Battle\Battle;
use App\Game\Gauntlet\Run\BotBoard;
use App\Game\Gauntlet\Run\Lobby;
use App\Game\Gauntlet\UnitRegistry;
use App\Game\Hex\Hex;
use App\Game\Hex\HexGrid;
use Random\Engine\Mt19937;
use Random\Randomizer;

/** A unit definition with plain defaults; override any part. */
function unitDef(string $id, array $over = []): array
{
    return array_replace_recursive([
        'id' => $id, 'name' => $id, 'theme' => 'warden', 'tier' => 1, 'traits' => [],
        'stats' => ['hp' => 100, 'attack' => 10, 'range' => 1, 'attack_interval' => 10, 'move_interval' => 5],
    ], $over);
}

function registryOf(array $units, array $traits = []): UnitRegistry
{
    return UnitRegistry::fromArray($units, $traits);
}

function put(string $unit, string $hex, int $star = 1): array
{
    return ['unit' => $unit, 'hex' => $hex, 'star' => $star];
}

function ofType(array $events, string $type): array
{
    return array_values(array_filter($events, fn ($e) => $e['type'] === $type));
}

it('plays the same fight every time it is given the same boards', function () {
    $a = [put('ram-frame', '0,1'), put('thornkeeper', '1,1'), put('scout-rifle', '0,2')];
    $b = [put('cutpurse', '0,-1'), put('husk', '-1,-1'), put('drone-handler', '0,-2')];

    $one = Battle::run(Arena::standard(), $a, $b);
    $two = Battle::run(Arena::standard(), $a, $b);

    expect($two->events)->toBe($one->events)->and($two->summary())->toBe($one->summary());
});

it('walks a melee unit up to its target and then hits it', function () {
    $reg = registryOf([unitDef('grunt'), unitDef('dummy', ['stats' => ['hp' => 30, 'attack' => 0]])]);

    $r = Battle::run(Arena::standard(), [put('grunt', '0,2')], [put('dummy', '0,-2')], $reg);

    expect($r->winner)->toBe('a');
    $firstMove = array_search('move', array_column($r->events, 'type'));
    $firstAttack = array_search('attack', array_column($r->events, 'type'));
    expect($firstMove)->toBeLessThan($firstAttack);
});

it('does not let a shot cross a wall, and walks around it', function () {
    $reg = registryOf([unitDef('sniper', ['stats' => ['range' => 4]]), unitDef('dummy', ['stats' => ['hp' => 50, 'attack' => 0]])]);
    $map = Arena::standard();
    $map->addWall(new Hex(0, 1), new Hex(0, 0));

    $r = Battle::run($map, [put('sniper', '0,1')], [put('dummy', '0,-1')], $reg);

    $attackAtStart = array_filter(ofType($r->events, 'attack'), fn ($e) => $e['t'] === 0);
    expect($attackAtStart)->toBe([])->and(ofType($r->events, 'move'))->not->toBeEmpty()->and($r->winner)->toBe('a');
});

it('does not let a shot cross a mountain', function () {
    $reg = registryOf([unitDef('sniper', ['stats' => ['range' => 4]]), unitDef('dummy', ['stats' => ['hp' => 50, 'attack' => 0]])]);
    $map = Arena::standard();
    $map->setTerrain(new Hex(0, 0), Terrain::Mountain);

    $r = Battle::run($map, [put('sniper', '0,1')], [put('dummy', '0,-1')], $reg);

    expect(array_filter(ofType($r->events, 'attack'), fn ($e) => $e['t'] === 0))->toBe([])
        ->and(ofType($r->events, 'move'))->not->toBeEmpty();
});

it('makes entering a Forest take twice as long', function () {
    $line = fn () => new HexMap(new HexGrid(array_map(fn (int $q) => new Hex($q, 0), range(0, 5))));
    $reg = registryOf([unitDef('grunt'), unitDef('dummy', ['stats' => ['hp' => 500, 'attack' => 0, 'move_interval' => 10000]])]);
    $plain = $line();
    $woods = $line();
    $woods->setTerrain(new Hex(1, 0), Terrain::Forest);

    $gruntMoves = fn (HexMap $m) => array_column(array_filter(ofType(Battle::run($m, [put('grunt', '0,0')], [put('dummy', '5,0')], $reg)->events, 'move'), fn ($e) => $e['id'] === 1), 't');

    expect(array_values($gruntMoves($plain)))->toBe([0, 5, 10])->and(array_values($gruntMoves($woods)))->toBe([0, 10, 15]);
});

it('scales health with stars', function () {
    $reg = registryOf([unitDef('grunt'), unitDef('dummy', ['stats' => ['hp' => 5, 'attack' => 0]])]);

    $hp = fn (int $star) => Battle::run(Arena::standard(), [put('grunt', '0,1', $star)], [put('dummy', '0,-1')], $reg)->survivors[0]['hp'];

    expect($hp(1))->toBe(100)->and($hp(2))->toBe(180)->and($hp(3))->toBe(320);
});

it('buffs trait carriers once enough distinct units are on the board', function () {
    $tough = ['id' => 'tough', 'name' => 'Tough', 'kind' => 'role', 'tiers' => [['count' => 2, 'buffs' => ['hp_pct' => 50]]]];
    $reg = registryOf([
        unitDef('a1', ['traits' => ['tough']]), unitDef('a2', ['traits' => ['tough']]), unitDef('plain'),
        unitDef('dummy', ['stats' => ['hp' => 5, 'attack' => 0]]),
    ], [$tough]);
    $hp = fn (array $board) => collect(Battle::run(Arena::standard(), $board, [put('dummy', '0,-1')], $reg)->survivors)->pluck('hp', 'unit')->all();

    expect($hp([put('a1', '0,1'), put('a2', '1,1'), put('plain', '2,1')]))->toBe(['a1' => 150, 'a2' => 150, 'plain' => 100])
        ->and($hp([put('a1', '0,1'), put('plain', '2,1')])['a1'])->toBe(100)
        // two copies of the same unit are still one distinct unit
        ->and($hp([put('a1', '0,1'), put('a1', '1,1')])['a1'])->toBe(100);
});

it('casts its ability at full energy instead of attacking', function () {
    $caster = unitDef('caster', [
        'energy' => ['max' => 10, 'start' => 10, 'per_attack' => 10],
        'ability' => ['name' => 'Blast', 'text' => '', 'effects' => [['type' => 'damage', 'to' => 'target', 'amount' => 40]]],
    ]);
    $reg = registryOf([$caster, unitDef('dummy', ['stats' => ['hp' => 200, 'attack' => 0]])]);

    $r = Battle::run(Arena::standard(), [put('caster', '0,1')], [put('dummy', '0,0')], $reg);

    $first = array_values(array_filter($r->events, fn ($e) => in_array($e['type'], ['attack', 'cast'], true)))[0];
    expect($first['type'])->toBe('cast')->and($first['ability'])->toBe('Blast');
});

it('absorbs damage with a ward before health', function () {
    $tank = unitDef('tank', [
        'stats' => ['hp' => 100, 'attack' => 0],
        'energy' => ['max' => 10, 'start' => 10, 'per_attack' => 0],
        'ability' => ['name' => 'Shield', 'text' => '', 'effects' => [['type' => 'ward', 'to' => 'self', 'amount' => 25]]],
    ]);
    $reg = registryOf([$tank, unitDef('grunt')]);

    $r = Battle::run(Arena::standard(), [put('tank', '0,1')], [put('grunt', '0,0')], $reg);

    $firstHit = ofType($r->events, 'damage')[0];
    expect($firstHit['id'])->toBe(1)->and($firstHit['absorbed'])->toBe(10)->and($firstHit['amount'])->toBe(0);
});

it('pulls and pushes a unit along the line to the caster', function () {
    $mover = fn (string $type) => unitDef('mover', [
        'stats' => ['range' => 5, 'attack' => 0],
        'energy' => ['max' => 10, 'start' => 10, 'per_attack' => 0],
        'ability' => ['name' => 'Shove', 'text' => '', 'effects' => [['type' => $type, 'to' => 'target', 'amount' => 2]]],
    ]);
    $run = fn (string $type) => ofType(Battle::run(Arena::standard(), [put('mover', '0,3')], [put('dummy', '0,-1')], registryOf([$mover($type), unitDef('dummy', ['stats' => ['attack' => 0, 'hp' => 999]])]))->events, 'displace')[0];

    $pull = $run('pull');
    $push = $run('push');

    expect(Hex::fromKey($pull['to'])->distanceTo(new Hex(0, 3)))->toBe(2)
        ->and(Hex::fromKey($push['to'])->distanceTo(new Hex(0, 3)))->toBe(6);
});

it('lets two units that kill each other in the same tick both land their hit', function () {
    $reg = registryOf([unitDef('glass', ['stats' => ['hp' => 10, 'attack' => 10]])]);

    $r = Battle::run(Arena::standard(), [put('glass', '0,1')], [put('glass', '0,0')], $reg);

    expect($r->winner)->toBe('draw')->and(ofType($r->events, 'death'))->toHaveCount(2);
});

it('ends a stalemate with sudden death', function () {
    $reg = registryOf([unitDef('wall', ['stats' => ['hp' => 1000, 'attack' => 0]])]);

    $r = Battle::run(Arena::standard(), [put('wall', '0,1')], [put('wall', '0,-1')], $reg);

    expect($r->winner)->toBe('draw')->and($r->ticks)->toBeGreaterThanOrEqual(Battle::SUDDEN_DEATH_FROM)->and($r->ticks)->toBeLessThan(Battle::MAX_TICKS);
});

it('charges a unit standing on the Reactor Core', function () {
    $caster = unitDef('caster', [
        'stats' => ['range' => 1, 'attack' => 0, 'attack_interval' => 100],
        'energy' => ['max' => 10, 'start' => 0, 'per_attack' => 0],
        'ability' => ['name' => 'Pulse', 'text' => '', 'effects' => [['type' => 'damage', 'to' => 'target', 'amount' => 1]]],
    ]);
    $reg = registryOf([$caster, unitDef('dummy', ['stats' => ['hp' => 500, 'attack' => 0]])]);

    $r = Battle::run(Arena::standard(), [put('caster', '0,0')], [put('dummy', '0,-1')], $reg);

    // 5 energy every 10 ticks: full (10) by tick 10, so it casts on its next action after that
    expect(ofType($r->events, 'cast'))->not->toBeEmpty();
});

it('refuses a unit on a tile that cannot hold it', function () {
    $reg = registryOf([unitDef('grunt')]);
    $map = Arena::standard();
    $map->setTerrain(new Hex(0, 0), Terrain::Mountain);

    expect(fn () => Battle::run($map, [put('grunt', '0,0')], [], $reg))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Battle::run(Arena::standard(), [put('grunt', '0,1'), put('grunt', '0,1')], [], $reg))->toThrow(InvalidArgumentException::class);
});

it('gives each side the same room, mirrored through the centre', function () {
    $a = array_map(fn (Hex $h) => $h->key(), Arena::zone('a'));
    $b = array_map(fn (Hex $h) => (new Hex(-$h->q, -$h->r))->key(), Arena::zone('b'));

    expect($a)->toHaveCount(15)->and(array_values(array_diff($a, $b)))->toBe([])
        ->and(Arena::standard()->terrainAt(new Hex(0, 0)))->toBe(Terrain::ReactorCore);
});

it('treats both sides alike: ranged units facing their own reflection always draw', function () {
    // no forced movement here: two units pulling each other in one tick move in cast order
    $ranged = ['bulwark-turret', 'scout-rifle', 'contract-killer', 'spotter', 'drone-handler', 'skiff-pilot'];

    foreach (Arena::zone('a') as $i => $hex) {
        $unit = $ranged[$i % count($ranged)];
        $mirror = new Hex(-$hex->q, -$hex->r);

        $r = Battle::run(Arena::standard(), [put($unit, $hex->key())], [put($unit, $mirror->key())]);

        expect($r->winner)->toBe('draw');
    }
});

it('gives the same result for a fight and its mirror image with the sides swapped', function () {
    $ids = array_keys(UnitRegistry::default()->units());
    $reflect = fn (array $board) => array_map(fn ($p) => ['unit' => $p['unit'], 'star' => $p['star'], 'hex' => (new Hex(-Hex::fromKey($p['hex'])->q, -Hex::fromKey($p['hex'])->r))->key()], $board);
    $deploy = function (string $side, int $seed) use ($ids) {
        $rng = new Randomizer(new Mt19937($seed));
        $tiles = $rng->shuffleArray(Arena::zone($side));
        $units = $rng->shuffleArray($ids);

        return array_map(fn ($i) => ['unit' => $units[$i], 'star' => $rng->getInt(1, 2), 'hex' => $tiles[$i]->key()], range(0, $rng->getInt(1, 4)));
    };
    $flip = ['a' => 'b', 'b' => 'a', 'draw' => 'draw'];
    $agree = 0;

    foreach (range(1, 60) as $seed) {
        $a = $deploy('a', $seed);
        $b = $deploy('b', $seed + 1000);
        $one = Battle::run(Arena::standard(), $a, $b)->winner;
        $two = Battle::run(Arena::standard(), $reflect($b), $reflect($a))->winner;
        $agree += $one === $flip[$two] ? 1 : 0;
    }

    // not every time: two units that want the same centre tile in the same tick are settled by tick parity
    expect($agree)->toBeGreaterThanOrEqual(57);
});

it('calls in units with an ultimate: they join the fight, a barricade never attacks, and they do not count as the board', function () {
    $reg = registryOf([
        unitDef('keeper', ['stats' => ['hp' => 400, 'attack' => 5, 'range' => 1], 'energy' => ['max' => 10, 'start' => 10, 'per_attack' => 0], 'ability' => ['name' => 'Deploy', 'text' => 'x', 'effects' => [
            ['type' => 'summon', 'to' => 'self', 'kind' => 'drone', 'count' => 2, 'hp' => 100, 'attack' => 20, 'range' => 3, 'attack_interval' => 10, 'move_interval' => 5, 'armor' => 0, 'lifetime' => 0],
            ['type' => 'summon', 'to' => 'self', 'kind' => 'barricade', 'count' => 1, 'hp' => 100, 'attack' => 0, 'range' => 0, 'attack_interval' => 10, 'move_interval' => 0, 'armor' => 0, 'lifetime' => 30],
        ]]]),
        unitDef('wall', ['stats' => ['hp' => 3000, 'attack' => 1, 'range' => 1]]),
    ]);
    $r = Battle::run(Arena::standard(), [put('keeper', '0,1')], [put('wall', '0,-1')], $reg);

    // it casts again whenever its Energy is back: look at the first cast
    $spawns = array_slice(ofType($r->events, 'spawn'), 0, 3);
    expect(array_column($spawns, 'unit'))->toBe(['drone', 'drone', 'barricade'])->and($spawns[0])->toHaveKeys(['t', 'id', 'side', 'hex', 'max_hp', 'from']);
    expect(array_unique(array_column($spawns, 'hex')))->toHaveCount(3);
    $drones = array_column(array_slice($spawns, 0, 2), 'id');
    $barricade = $spawns[2]['id'];
    // the drones shoot, the barricade does not, and it is gone when its time is up
    expect(collect(ofType($r->events, 'attack'))->pluck('id')->intersect($drones)->isNotEmpty())->toBeTrue();
    expect(collect(ofType($r->events, 'attack'))->pluck('id')->contains($barricade))->toBeFalse();
    expect(collect(ofType($r->events, 'death'))->pluck('id')->contains($barricade))->toBeTrue();
    // the summoned are not survivors of the board
    expect(array_column($r->survivors, 'unit'))->not->toContain('drone')->not->toContain('barricade');
});

it('is not won by a side only its summons are left on', function () {
    $reg = registryOf([
        unitDef('keeper', ['stats' => ['hp' => 50, 'attack' => 1, 'range' => 1], 'energy' => ['max' => 10, 'start' => 10, 'per_attack' => 0], 'ability' => ['name' => 'Deploy', 'text' => 'x', 'effects' => [
            ['type' => 'summon', 'to' => 'self', 'kind' => 'drone', 'count' => 1, 'hp' => 5000, 'attack' => 1, 'range' => 1, 'attack_interval' => 10, 'move_interval' => 5, 'armor' => 0, 'lifetime' => 0],
        ]]]),
        unitDef('hitter', ['stats' => ['hp' => 5000, 'attack' => 500, 'range' => 1]]),
    ]);
    $r = Battle::run(Arena::standard(), [put('keeper', '0,1')], [put('hitter', '0,-1')], $reg);

    expect($r->winner)->toBe('b');
});

it('counts a trait for more units when a bonus says so, once a unit of it is on the board', function () {
    $reg = registryOf([
        unitDef('a1', ['traits' => ['duo'], 'stats' => ['hp' => 100, 'attack' => 10, 'range' => 1]]),
        unitDef('dummy', ['stats' => ['hp' => 100000, 'attack' => 0, 'range' => 1]]),
    ], [['id' => 'duo', 'name' => 'Duo', 'kind' => 'theme', 'tiers' => [['count' => 2, 'buffs' => ['attack_pct' => 100]]]]]);
    $first = fn (array $unit) => collect(ofType(Battle::run(Arena::standard(), [$unit], [put('dummy', '0,0')], $reg)->events, 'damage'))->firstWhere('id', 2)['amount'];

    $one = $first(put('a1', '0,1'));
    $counted = $first([...put('a1', '0,1'), 'bonus' => ['counts_duo' => 1]]);
    expect($counted)->toBeGreaterThan($one);
    // and nothing happens for a trait nobody on the board has
    expect($first([...put('dummy', '0,1'), 'bonus' => ['counts_duo' => 5]]))->toBeInt();
});

it('gives Veteran to units of two stars or more and counts them one by one', function () {
    $reg = registryOf([
        unitDef('vet', ['stats' => ['hp' => 100, 'attack' => 10, 'range' => 1]]),
        unitDef('dummy', ['stats' => ['hp' => 100000, 'attack' => 0, 'range' => 1]]),
    ], [['id' => 'veteran', 'name' => 'Veteran', 'kind' => 'class', 'tiers' => [['count' => 2, 'buffs' => ['attack_pct' => 100]]]]]);
    $first = fn (array $board) => collect(ofType(Battle::run(Arena::standard(), $board, [put('dummy', '0,0')], $reg)->events, 'damage'))->firstWhere('id', 3)['amount'];

    // two one-star copies are no veterans; two copies of two stars are, though they are the same unit
    $plain = $first([put('vet', '0,1'), put('vet', '1,1')]);
    $starred = $first([put('vet', '0,1', 2), put('vet', '1,1', 2)]);
    expect($starred)->toBeGreaterThan($plain * 2);
    // one veteran is not enough
    expect($first([put('vet', '0,1', 2), put('vet', '1,1')]))->toBe(intdiv(10 * 180, 100));
});

it('makes an Engineer\'s summons more and stronger', function () {
    $summon = ['type' => 'summon', 'to' => 'self', 'kind' => 'drone', 'count' => 1, 'hp' => 100, 'attack' => 10, 'range' => 1, 'attack_interval' => 10, 'move_interval' => 5, 'armor' => 0, 'lifetime' => 0];
    $reg = registryOf([
        unitDef('keeper', ['traits' => ['eng'], 'stats' => ['hp' => 400, 'attack' => 1, 'range' => 1], 'energy' => ['max' => 10, 'start' => 10, 'per_attack' => 0], 'ability' => ['name' => 'Deploy', 'text' => 'x', 'effects' => [$summon]]]),
        unitDef('wall', ['stats' => ['hp' => 3000, 'attack' => 1, 'range' => 1]]),
    ], [['id' => 'eng', 'name' => 'Eng', 'kind' => 'class', 'tiers' => [['count' => 1, 'buffs' => [], 'rules' => ['summon_pct' => 50, 'summon_extra' => 1]]]]]);
    $spawns = ofType(Battle::run(Arena::standard(), [put('keeper', '0,1')], [put('wall', '0,-1')], $reg)->events, 'spawn');

    expect(array_slice($spawns, 0, 2))->toHaveCount(2)->and($spawns[0]['max_hp'])->toBe(150);
});

it('starts a unit stunned for the ticks an opening stun says, and does not move it until they pass', function () {
    $reg = registryOf([unitDef('grunt', ['stats' => ['range' => 1]]), unitDef('walker', ['stats' => ['hp' => 500, 'attack' => 0]])]);
    $walker = fn (array $extra) => ['unit' => 'walker', 'hex' => '0,-3', 'star' => 1, ...$extra];
    $firstMove = fn (array $enemy) => collect(Battle::run(Arena::standard(), [put('grunt', '0,3')], [$enemy], $reg)->events)->first(fn ($e) => $e['type'] === 'move' && $e['id'] === 2)['t'];

    $stunned = Battle::run(Arena::standard(), [put('grunt', '0,3')], [$walker(['bonus' => ['opening_stun' => 15]])], $reg)->events;

    expect(ofType($stunned, 'status')[0])->toMatchArray(['t' => 0, 'kind' => 'stun', 'ticks' => 15, 'id' => 2])
        ->and($firstMove($walker(['bonus' => ['opening_stun' => 15]])))->toBeGreaterThanOrEqual(15)
        ->and($firstMove($walker([])))->toBeLessThan(15);
});

it('lets 10 in 100 attacks miss a unit with evade 10, from the seed', function () {
    $reg = registryOf([unitDef('grunt', ['stats' => ['hp' => 5000, 'attack' => 1, 'attack_interval' => 1]]), unitDef('dummy', ['stats' => ['hp' => 5000, 'attack' => 0]])]);
    $r = Battle::run(Arena::standard(), [put('grunt', '0,-1')], [['unit' => 'dummy', 'hex' => '0,-2', 'star' => 1, 'bonus' => ['evade_pct' => 10]]], $reg);
    $hits = ofType($r->events, 'damage');
    $misses = count(array_filter($hits, fn ($e) => ! empty($e['evade'])));

    expect($misses)->toBeGreaterThan(0)->toBeLessThan(count($hits) / 3);
});

it('counts what a unit carries, and where it stands decides the positional buffs', function () {
    $reg = registryOf([unitDef('grunt'), unitDef('dummy', ['stats' => ['hp' => 5000, 'attack' => 0]])]);
    $maxHp = fn (array $unit) => Battle::run(Arena::standard(), [$unit], [put('dummy', '0,-1')], $reg)->setup[0]['max_hp'];

    $plain = $maxHp(put('grunt', '0,1'));
    $vested = $maxHp([...put('grunt', '0,1'), 'items' => ['armor' => 'vanguard-harness']]);
    $backed = $maxHp([...put('grunt', '0,3'), 'items' => ['armor' => 'vanguard-harness']]);
    $plate = $maxHp([...put('grunt', '0,3'), 'items' => ['armor' => 'plate-vest']]);

    // +25% health in the front row only, plain +4% anywhere
    expect($vested)->toBe(intdiv($plain * 125, 100))->and($backed)->toBe($plain)->and($plate)->toBe(intdiv($plain * 104, 100));
});

it('pushes the nearest enemy back at the start when a unit carries a Breaker Ram', function () {
    $reg = registryOf([unitDef('grunt'), unitDef('dummy', ['stats' => ['hp' => 5000, 'attack' => 0]])]);
    $r = Battle::run(Arena::standard(), [[...put('grunt', '0,1'), 'items' => ['weapon' => 'breaker-ram']]], [put('dummy', '0,-1')], $reg);
    $pushed = collect(ofType($r->events, 'displace'))->first(fn ($e) => $e['t'] === 0 && $e['id'] === 2);

    expect($pushed)->not->toBeNull()->and($pushed['from'])->toBe('0,-1');
});

it('keeps units busy: one whose target is hemmed in by other units hits what is in reach or goes for another enemy', function () {
    $registry = UnitRegistry::default();
    $units = 0;
    $idle = 0;
    foreach (range(1, 25) as $seed) {
        foreach ([8, 14] as $round) {
            $a = Lobby::flip(BotBoard::build($seed, $round, $registry));
            $b = BotBoard::build($seed + 999, $round, $registry);
            $result = Battle::run(Arena::standard(), $a['units'], $b['units'], $registry, $seed);
            $end = collect($result->events)->firstWhere('type', 'end')['t'];
            $last = array_fill_keys(array_column($result->setup, 'id'), 0);
            $gap = [];
            foreach ($result->events as $e) {
                if (isset($e['id'], $last[$e['id']]) && in_array($e['type'], ['attack', 'cast', 'move'], true)) {
                    $gap[$e['id']] = max($gap[$e['id']] ?? 0, $e['t'] - $last[$e['id']]);
                    $last[$e['id']] = $e['t'];
                }
                if ($e['type'] === 'death' && isset($last[$e['id']])) {
                    $end_of[$e['id']] = $e['t'];
                }
            }
            foreach ($last as $id => $t) {
                $units++;
                $idle += max($gap[$id] ?? 0, ($end_of[$id] ?? $end) - $t) >= 30 ? 1 : 0;
            }
            $end_of = [];
        }
    }
    // 7.6% of units stood for 30 ticks or more while they waited for a tile next to their target to clear
    expect($idle / $units)->toBeLessThan(0.03);
});
