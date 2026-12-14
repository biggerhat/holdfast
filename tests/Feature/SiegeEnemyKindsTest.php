<?php

use App\Game\Gauntlet\UnitRegistry;
use App\Game\Hex\Hex;
use App\Game\Siege\SiegeEngine;
use App\Game\Siege\SiegeMap;
use App\Game\Siege\SiegeRules;
use App\Game\Siege\Waves;
use App\Game\Siege\WaveSim;

/** @return array<string, true> every tile touching the core but one: the "one hole" a maze player leaves */
function siegeRingButOne(string $open): array
{
    $ring = [];
    foreach (SiegeMap::core()->neighbors() as $n) {
        if ($n->key() !== $open) {
            $ring[$n->key()] = true;
        }
    }

    return $ring;
}

function siegeEnemy(int $id, string $kind = 'walk', ?string $perk = null, int $lane = 0, int $hp = 400): array
{
    return ['id' => $id, 'unit' => 'x', 'name' => 'x', 'tier' => 1, 'hp' => $hp, 'armor' => 0, 'move' => 4, 'lane' => $lane, 'boss' => false, 'bounty' => 1, 'kind' => $kind, 'perk' => $perk];
}

/** The tiles an enemy of this kind stepped on in a lone run through the ring, and what the wave reported. */
function siegeRunThrough(string $kind, array $blocked, array $barricades = []): array
{
    $map = new SiegeMap(6);
    $r = WaveSim::run($map, $blocked, [], [], [siegeEnemy(0, $kind)], 12, 0, $barricades);

    return [$r, array_map(fn (array $s) => $s[1], $r['enemies'][0]['steps'])];
}

it('walks round barricades, however many, to the one hole', function () {
    $open = (new Hex(0, 0))->neighbors()[0]->key();
    $ring = siegeRingButOne($open);
    [$r, $steps] = siegeRunThrough('walk', $ring, $ring);
    expect(array_intersect($steps, array_keys($ring)))->toBe([])->and($r['broken'])->toBe([])->and($r['enemies'][0]['end'][1])->toBe('leaked');
});

it('flies over every structure: a ring of barricades does not make it walk the long way', function () {
    $open = (new Hex(0, 0))->neighbors()[0]->key();
    $ring = siegeRingButOne($open);
    $over = false;
    // a lane whose shortest way to the core is through a blocked tile
    foreach (range(0, 5) as $lane) {
        $map = new SiegeMap(6);
        $r = WaveSim::run($map, $ring, [], [], [siegeEnemy(0, 'fly', null, $lane)], 12, 0, $ring);
        $over = $over || array_intersect(array_map(fn (array $s) => $s[1], $r['enemies'][0]['steps']), array_keys($ring)) !== [];
    }
    expect($over)->toBeTrue();
});

it('breaks barricades down, which takes time and leaves them wrecked', function () {
    $open = (new Hex(0, 0))->neighbors()[0]->key();
    $ring = siegeRingButOne($open);
    $found = false;
    foreach (range(0, 5) as $lane) {
        $map = new SiegeMap(6);
        $r = WaveSim::run($map, $ring, [], [], [siegeEnemy(0, 'break', null, $lane)], 12, 0, $ring, ['break_ticks' => 20]);
        if ($r['broken'] !== []) {
            $found = true;
            [$tick, $hex] = $r['broken'][0];
            expect($r['wrecked'])->toContain($hex)->and($ring)->toHaveKey($hex);
            // it stood at the barricade for the whole of the breaking time before stepping through
            $stepsOnto = collect($r['enemies'][0]['steps'])->first(fn (array $s) => $s[1] === $hex);
            expect($stepsOnto[0])->toBeGreaterThanOrEqual($tick);
            // and a wall of barricades is a delay, not a way out: it still got to the core
            expect($r['enemies'][0]['end'][1])->toBe('leaked');
            break;
        }
    }
    expect($found)->toBeTrue();
});

it('has a Field Medic mend the wounded beside it', function () {
    $map = new SiegeMap(6);
    $spawn = $map->spawns()[0];
    $tower = [['hex' => $spawn->neighbors()[0]->key(), 'damage' => 100, 'range' => 3, 'every' => 4, 'perk' => null, 'champion' => false]];
    $r = WaveSim::run($map, [], $tower, [], [siegeEnemy(0, 'walk', null, 0, 900), siegeEnemy(1, 'walk', 'heal', 0, 900)], 3, 0, [], ['heal_every' => 5, 'heal_pct' => 10]);
    expect($r['heals'])->not->toBeEmpty();
    foreach ($r['heals'] as [$tick, $id, $hp]) {
        expect($id)->toBe(0)->and($hp)->toBeLessThanOrEqual(900);
    }
});

it('has a Standard Bearer hurry the enemy beside it', function () {
    $map = new SiegeMap(6);
    $alone = WaveSim::run($map, [], [], [], [siegeEnemy(0, 'walk', null, 0)], 12);
    $rallied = WaveSim::run($map, [], [], [], [siegeEnemy(0, 'walk', null, 0), siegeEnemy(1, 'walk', 'rally', 0)], 1, 0, [], ['rally_pct' => 50]);
    expect($rallied['enemies'][0]['end'][0])->toBeLessThan($alone['enemies'][0]['end'][0]);
});

it('brings the support units in only after their wave', function () {
    $rules = SiegeRules::default();
    $waves = new Waves(UnitRegistry::default(), $rules);
    $perks = fn (int $n) => collect($waves->wave(7, $n)['enemies'])->pluck('perk')->filter()->unique()->values()->all();
    $early = collect(range(1, 5))->flatMap(fn (int $n) => $perks($n))->unique()->all();
    $mid = collect(range(6, 9))->flatMap(fn (int $n) => $perks($n))->unique()->all();
    $late = collect(range(10, 20))->flatMap(fn (int $n) => $perks($n))->unique()->all();
    expect($early)->toBe([])->and($mid)->toBe(['heal'])->and($late)->toContain('heal', 'rally');
    // fliers and siege units are told from their traits
    $kinds = collect(range(1, 20))->flatMap(fn (int $n) => collect($waves->wave(7, $n)['enemies'])->pluck('kind'))->unique()->sort()->values()->all();
    expect($kinds)->toBe(['break', 'fly', 'walk']);
});

it('loses the barricades a siege unit broke, and keeps the rest', function () {
    $units = UnitRegistry::default();
    for ($seed = 1; $seed < 40; $seed++) {
        $e = new SiegeEngine($seed, 'warden', $units, SiegeRules::default());
        $e->gold = 500;
        foreach (SiegeMap::core()->neighbors() as $i => $n) {
            if ($i > 0) {
                $e->act(1, ['type' => 'build', 'kind' => 'barricade', 'hex' => $n->key()]);
            }
        }
        $before = count($e->structures);
        for ($w = 0; $w < 12 && ! $e->isFinished(); $w++) {
            $e->act(1, ['type' => 'start_wave']);
            if (count($e->structures) < $before) {
                expect($e->last['wrecked'])->not->toBeEmpty();
                foreach ($e->last['wrecked'] as $key) {
                    expect($e->structures)->not->toHaveKey($key);
                }

                return;
            }
        }
    }
    $this->fail('no wave broke a barricade in 40 seeds');
});
