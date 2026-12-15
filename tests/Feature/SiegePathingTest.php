<?php

use App\Game\Board\Board;
use App\Game\Engine\RuleViolation;
use App\Game\Gauntlet\UnitRegistry;
use App\Game\Hex\Hex;
use App\Game\Siege\Pathing;
use App\Game\Siege\SiegeBot;
use App\Game\Siege\SiegeEngine;
use App\Game\Siege\SiegeMap;
use App\Game\Siege\SiegeRules;
use App\Game\Siege\WaveSim;

function pathingEngine(array $rules = [], int $seed = 7): SiegeEngine
{
    $e = new SiegeEngine($seed, 'marksman', app(UnitRegistry::class), SiegeRules::default()->with($rules));
    $e->gold = 500;

    return $e;
}

/** @return array<string, int> a barricade on every edge round the core, at this Health */
function pathingRing(int $hp = 80): array
{
    $ring = [];
    foreach (SiegeMap::core()->neighbors() as $n) {
        $ring[Board::edgeKey(SiegeMap::core(), $n)] = $hp;
    }

    return $ring;
}

function pathingFoe(int $id = 0, string $kind = 'walk', int $lane = 0, int $hp = 4000, array $more = []): array
{
    return ['id' => $id, 'unit' => 'x', 'name' => 'x', 'tier' => 1, 'hp' => $hp, 'armor' => 0, 'move' => 6, 'lane' => $lane, 'boss' => false, 'bounty' => 1, 'kind' => $kind, 'perk' => null, 'hit' => 40, 'hit_every' => 10, ...$more];
}

/** The sim the way the engine runs it: costed, with the Health of what stands. */
function pathingRun(array $enemies, array $world = [], array $defenders = [], array $blocked = [], int $every = 12, array $cfgChanges = []): array
{
    $rules = SiegeRules::default()->with(['pathing' => $cfgChanges]);
    $world += ['structs' => [], 'walls' => [], 'max' => [], 'rubble' => [], 'moat' => [], 'deaths' => [], 'wave' => 10];
    $world['max'] += [...$world['structs'], ...$world['walls']];
    $edges = array_map(fn () => true, $world['walls']);

    return WaveSim::run(new SiegeMap(6), $blocked, $defenders, [], $enemies, $every, 0, $edges, $rules->d, null, $world);
}

it('lets a full enclosure be built: walls are a price, not a stop', function () {
    $e = pathingEngine();
    foreach (SiegeMap::core()->neighbors() as $n) {
        $e->act(1, ['type' => 'build_wall', 'hex' => '0,0', 'to' => $n->key()]);
    }
    expect($e->barricades)->toHaveCount(6)->and($e->pathsOpen())->toBeTrue();
    // and the enemy comes through it rather than stopping at it
    $r = pathingRun([pathingFoe()], ['walls' => pathingRing()]);
    expect($r['breaches'])->not->toBeEmpty()->and($r['enemies'][0]['end'][1])->toBe('leaked')->and($r['wrecked'])->not->toBeEmpty();
});

it('walks round a wall that is cheaper to avoid than to break, and through one that is not', function () {
    $core = SiegeMap::core();
    // one wall across the way: the detour round the end of it is short, so a walker takes it
    $wall = [Board::edgeKey(new Hex(1, 0), new Hex(2, 0)) => 300];
    $r = pathingRun([pathingFoe(0, 'walk', 1)], ['walls' => $wall]);
    expect($r['breaches'])->toBe([]);
    // all six round the core: no way round, so it breaks one
    $r = pathingRun([pathingFoe(0, 'walk', 1)], ['walls' => pathingRing(300)]);
    expect($r['breaches'])->toHaveCount(1)->and($core->key())->toBe('0,0');
});

it('prices a damaged wall lower, so others join the breach', function () {
    $map = new SiegeMap(6);
    $cfg = SiegeRules::default()->d['pathing'];
    $profile = Pathing::profiles([pathingFoe()], $cfg)['walk'];
    $cost = fn (int $hp) => Pathing::field($map, $cfg, 'walk', false, 10, [], [], [Board::edgeKey(new Hex(1, 0), new Hex(0, 0)) => $hp], [], [], [], $profile)['extra']['edges'];
    $full = array_values($cost(300))[0];
    $worn = array_values($cost(60))[0];
    expect($worn)->toBeLessThan($full)->and($worn)->toBeGreaterThan(0);
});

it('gives each kind its own weights: rams care for walls least, skirmishers most', function () {
    $cfg = SiegeRules::default()->d['pathing'];
    $w = fn (string $kind) => Pathing::weights($cfg, $kind)['wall'];
    expect($w('break'))->toBeLessThan($w('walk'))->and($w('walk'))->toBeLessThan($w('leap'))
        ->and(Pathing::weights($cfg, 'break')['danger'])->toBe(0.0)
        ->and(Pathing::weights($cfg, 'walk', true)['wall'])->toBeLessThan($w('walk'));
});

it('counts danger from the towers only once the waves have learned to read it', function () {
    $map = new SiegeMap(6);
    $cfg = SiegeRules::default()->d['pathing'];
    $profile = Pathing::profiles([pathingFoe()], $cfg)['walk'];
    $fire = Pathing::fire($map, [['hex' => '2,0', 'damage' => 100, 'range' => 2, 'every' => 10, 'perk' => null, 'champion' => false]]);
    $steps = fn (int $wave) => Pathing::field($map, $cfg, 'walk', false, $wave, [], [], [], $fire, [], [], $profile)['extra']['tile_steps']['2,0'] ?? 0;
    expect($steps(1))->toBe(0.0)->and($steps(20))->toBeGreaterThan(0.0)->and(Pathing::dangerAwareness($cfg, 1))->toBe(0.0)->and(Pathing::dangerAwareness($cfg, 30))->toBe(1.0);
    // a ram does not mind the fire at all
    $ram = Pathing::field($map, $cfg, 'break', false, 20, [], [], [], $fire, [], [], Pathing::profiles([pathingFoe(0, 'break')], $cfg)['break'])['extra']['tile_steps']['2,0'] ?? 0;
    expect($ram)->toBe(0.0);
});

it('steers away from where its own have been dying', function () {
    $map = new SiegeMap(6);
    $cfg = SiegeRules::default()->d['pathing'];
    $profile = Pathing::profiles([pathingFoe()], $cfg)['walk'];
    $with = Pathing::field($map, $cfg, 'walk', false, 20, [], [], [], [], [], ['3,0' => 9], $profile);
    $without = Pathing::field($map, $cfg, 'walk', false, 20, [], [], [], [], [], [], $profile);
    expect($with['extra']['tile_steps']['3,0'])->toBeGreaterThan(0)->and($with['dist']['6,0'])->toBeGreaterThanOrEqual($without['dist']['6,0']);
});

it('has the enemy stop and break a tower in its way, and the tower falls to rubble', function () {
    $e = pathingEngine();
    $e->act(1, ['type' => 'build', 'kind' => 'tower', 'hex' => '1,0']);
    expect($e->hpOf('1,0'))->toBe(260)->and($e->maxHp('1,0'))->toBe(260);
    // a worn tower stays worn, until it is mended for gold
    $e->wear['1,0'] = 100;
    expect($e->hpOf('1,0'))->toBe(160)->and($e->repairCost('1,0'))->toBeGreaterThan(0);
    $gold = $e->gold;
    $e->act(1, ['type' => 'repair', 'hex' => '1,0']);
    expect($e->wear)->toBe([])->and($e->gold)->toBeLessThan($gold);
    expect(fn () => $e->act(1, ['type' => 'repair', 'hex' => '1,0']))->toThrow(RuleViolation::class, 'Nothing there');

    $r = pathingRun([pathingFoe(0, 'walk', 1), pathingFoe(1, 'walk', 1), pathingFoe(2, 'walk', 1)], ['structs' => ['1,0' => 30]], blocked: ['1,0' => true]);
    expect(collect($r['destroyed'])->pluck(1)->all())->toContain('1,0');
});

it('leaves rubble that cannot be built on for a while, and slows whoever crosses it', function () {
    $e = pathingEngine();
    $e->rubble['2,-1'] = 2;
    expect(fn () => $e->act(1, ['type' => 'build', 'kind' => 'tower', 'hex' => '2,-1']))->toThrow(RuleViolation::class, 'Rubble');
    $e->rubble['0,0|1,0'] = 1;
    expect(fn () => $e->act(1, ['type' => 'build_wall', 'hex' => '0,0', 'to' => '1,0']))->toThrow(RuleViolation::class, 'Rubble');
    // it rubbles after a wave, and then wears off
    $f = pathingEngine();
    $f->act(1, ['type' => 'place', 'hex' => '3,0']);
    $f->rubble = ['4,-4' => 2];
    $f->act(1, ['type' => 'start_wave']);
    expect($f->rubble)->toBe(['4,-4' => 1]);
});

it('keeps building away from where they come in', function () {
    $e = pathingEngine();
    expect(fn () => $e->act(1, ['type' => 'build', 'kind' => 'tower', 'hex' => '5,-5']))->toThrow(RuleViolation::class, 'Too close');
    $e->act(1, ['type' => 'build', 'kind' => 'tower', 'hex' => '4,-4']);
    expect($e->structures)->toHaveKey('4,-4');
});

it('reinforces a wall to a stronger one, and mends the wear on it', function () {
    $e = pathingEngine();
    $e->act(1, ['type' => 'build_wall', 'hex' => '0,0', 'to' => '1,0']);
    $edge = Board::edgeKey(new Hex(0, 0), new Hex(1, 0));
    expect($e->maxHp($edge, true))->toBe(80);
    $e->wear[$edge] = 50;
    $e->act(1, ['type' => 'upgrade_wall', 'hex' => '0,0', 'to' => '1,0']);
    expect($e->maxHp($edge, true))->toBe(170)->and($e->wear)->toBe([])->and($e->barricades[$edge]['level'])->toBe(2);
    $e->act(1, ['type' => 'upgrade_wall', 'hex' => '0,0', 'to' => '1,0']);
    expect(fn () => $e->act(1, ['type' => 'upgrade_wall', 'hex' => '0,0', 'to' => '1,0']))->toThrow(RuleViolation::class, 'as strong');
});

it('repairs everything it can afford, the most worn first', function () {
    $e = pathingEngine();
    $e->act(1, ['type' => 'build', 'kind' => 'tower', 'hex' => '1,0']);
    $e->act(1, ['type' => 'build', 'kind' => 'tower', 'hex' => '-1,0']);
    $e->wear = ['1,0' => 40, '-1,0' => 200];
    $e->gold = $e->repairCost('-1,0');
    $e->act(1, ['type' => 'repair_all']);
    expect($e->wear)->toBe(['1,0' => 40]);
    expect(fn () => $e->act(1, ['type' => 'repair_all']))->toThrow(RuleViolation::class);
});

it('wears what it hits down between waves, and carries the wear through a save', function () {
    $e = pathingEngine();
    foreach (SiegeMap::core()->neighbors() as $n) {
        $e->act(1, ['type' => 'build_wall', 'hex' => '0,0', 'to' => $n->key()]);
    }
    $e->wear = ['5,0' => 3];
    $e->rubble = ['2,2' => 2];
    $e->deaths = ['3,0' => 4];
    $back = SiegeEngine::fromArray($e->toArray(), app(UnitRegistry::class));
    expect($back->wear)->toBe(['5,0' => 3])->and($back->rubble)->toBe(['2,2' => 2])->and($back->deaths)->toBe(['3,0' => 4]);
});

it('forecasts where they will break in, before the wave comes', function () {
    $e = pathingEngine();
    expect($e->forecast()['routes'])->each(fn ($r) => $r->breach->toBeNull());
    foreach (SiegeMap::core()->neighbors() as $n) {
        $e->act(1, ['type' => 'build_wall', 'hex' => '0,0', 'to' => $n->key()]);
    }
    $routes = $e->forecast()['routes'];
    expect(collect($routes)->where('kind', 'walk')->every(fn ($r) => $r['breach'] !== null && $r['breach']['type'] === 'edge'))->toBeTrue()
        ->and($e->forecast()['flow'])->not->toBeEmpty()
        ->and(collect($e->paths())->every(fn ($p) => end($p) === '0,0'))->toBeTrue();
});

it('is no automatic win to wall the core in, or to funnel everything down one lane', function () {
    $held = fn (string $level) => collect(range(1, 3))->map(function (int $seed) use ($level) {
        $e = new SiegeEngine($seed, 'warden', app(UnitRegistry::class), SiegeRules::default());
        $bot = new SiegeBot($level);
        while (! $e->isFinished()) {
            $bot->act($e);
        }

        return $e->lives > 0 ? 1 : 0;
    })->sum();
    expect($held('enclosed'))->toBeLessThan(3)->and($held('funnel'))->toBeLessThan(3);
});

it('burns only whoever is breaking something down with oil', function () {
    $oil = [['hex' => '1,0', 'damage' => 200, 'range' => 1, 'every' => 5, 'perk' => 'oil', 'champion' => false]];
    $quiet = pathingRun([pathingFoe(0, 'walk', 1, 600)], ['structs' => ['1,0' => 900]], $oil, ['1,0' => true]);
    $breaking = pathingRun([pathingFoe(0, 'walk', 1, 600)], ['structs' => ['1,0' => 900], 'walls' => pathingRing(500)], $oil, ['1,0' => true]);
    expect($quiet['shots'])->toBe([])->and($breaking['shots'])->not->toBeEmpty();
});

it('slows whoever wades through a moat, and the moat blocks nothing', function () {
    $e = pathingEngine();
    $e->act(1, ['type' => 'build', 'kind' => 'moat', 'hex' => '2,0']);
    expect($e->blocked())->not->toHaveKey('2,0')->and($e->pathsOpen())->toBeTrue();
    $dry = pathingRun([pathingFoe(0, 'walk', 1)]);
    $wet = pathingRun([pathingFoe(0, 'walk', 1)], ['moat' => ['5,0', '4,0', '3,0', '2,0', '1,0']]);
    expect($wet['enemies'][0]['end'][0])->toBeGreaterThan($dry['enemies'][0]['end'][0]);
});

it('has a Siege Tower bridge a wall so that the others cross it', function () {
    $ring = pathingRing(5000);
    $r = pathingRun([pathingFoe(0, 'ladder', 1, 4000), pathingFoe(1, 'walk', 1, 4000)], ['walls' => $ring]);
    expect($r['bridges'])->not->toBeEmpty();
    [$tick, $edge] = $r['bridges'][0];
    // from the moment the bridge is down, nobody strikes that wall: they cross it
    expect(collect($r['smashes'])->filter(fn (array $m) => $m[2] === $edge && $m[0] >= $tick && $m[0] < $tick + 80)->count())->toBe(0)->and($r['enemies'][1]['end'][1])->toBe('leaked');
});

it('has a Tunneler surface beside the thickest of your defences, later than the rest', function () {
    $map = new SiegeMap(6);
    $tile = Pathing::emerge($map, ['2,0', '3,0', '2,1'], []);
    expect($tile)->not->toBeNull()->and(collect(['2,0', '3,0', '2,1'])->contains($tile->key()))->toBeFalse();
    $r = pathingRun([pathingFoe(0, 'tunnel', 3, 800)], ['structs' => ['2,0' => 900, '3,0' => 900, '2,1' => 900]], blocked: ['2,0' => true, '3,0' => true, '2,1' => true]);
    expect($r['emerge'])->toBe($tile->key())->and($r['enemies'][0]['steps'][0][1])->toBe($tile->key())->and($r['enemies'][0]['steps'][0][0])->toBeGreaterThanOrEqual(60);
    $e = pathingEngine();
    $e->act(1, ['type' => 'build', 'kind' => 'tower', 'hex' => '2,0']);
    $warn = $e->specialWarnings(['enemies' => [pathingFoe(0, 'tunnel')]]);
    expect($warn[0]['kind'])->toBe('tunnel')->and($warn[0]['tile'])->not->toBeNull();
});

it('has a Catapult shell the thickest knot of towers from a distance', function () {
    $structs = ['2,0' => 400, '2,1' => 400, '3,-1' => 400];
    $r = pathingRun([pathingFoe(0, 'artillery', 1, 4000, ['shell' => 120])], ['structs' => $structs], blocked: array_map(fn () => true, $structs));
    expect($r['shells'])->not->toBeEmpty()->and($r['destroyed'])->not->toBeEmpty();
});

it('gives an impatient lane a mood: a way far longer than the straight line', function () {
    $r = pathingRun([pathingFoe(0, 'walk', 1, 400)], ['walls' => pathingRing(5000)]);
    expect($r['enemies'][0])->toHaveKey('frustrated');
});

it('keeps the old sim behaviour when no pathing is given (the plain tests)', function () {
    $r = WaveSim::run(new SiegeMap(6), [], [], [], [pathingFoe(0, 'walk', 0, 100)], 12, 0, pathingRing() ? array_map(fn () => true, pathingRing()) : []);
    expect($r['breaches'] ?? [])->toBe([]);
});
