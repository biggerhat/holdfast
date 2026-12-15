<?php

use App\Game\Board\Board;
use App\Game\Engine\RuleViolation;
use App\Game\Gauntlet\UnitRegistry;
use App\Game\Siege\SiegeEngine;
use App\Game\Siege\SiegeMap;
use App\Game\Siege\SiegeRules;
use App\Game\Siege\Waves;
use App\Game\Siege\WaveSim;

function twistFoe(int $id, int $hp, string $kind = 'walk', int $move = 6): array
{
    return ['id' => $id, 'unit' => 'x', 'name' => 'x', 'tier' => 1, 'hp' => $hp, 'armor' => 0, 'move' => $move, 'lane' => 0, 'boss' => false, 'bounty' => 1, 'kind' => $kind, 'perk' => null];
}

it('draws a twist for some waves, never before the first it allows or on a boss wave, and the same one every time', function () {
    $rules = SiegeRules::default();
    $waves = new Waves(UnitRegistry::default(), $rules);
    $seen = [];
    foreach (range(1, 40) as $n) {
        $w = $waves->wave(11, $n);
        expect($w)->toBe($waves->wave(11, $n));
        if ($n < 3 || $n % 5 === 0) {
            expect($w['mutator'])->toBeNull();
        }
        $seen[] = $w['mutator'];
    }
    expect(array_filter($seen))->not->toBeEmpty()->and(array_unique(array_filter($seen)))->each->toBeIn(array_keys($rules->d['mutators']));
});

it('changes a wave the way its twist says', function () {
    $units = UnitRegistry::default();
    $plain = SiegeRules::default()->with(['mutator_chance' => 0]);
    foreach (['swarm', 'siege-train', 'forced-march', 'ironclad', 'plunder'] as $id) {
        $only = SiegeRules::default()->with(['mutator_chance' => 100]);
        // a seed and wave on which this twist is the one drawn
        [$seed, $n] = collect(range(1, 40))->crossJoin(range(3, 14))->first(fn (array $sn) => (new Waves($units, $only))->mutator($sn[0], $sn[1]) === $id);
        $base = (new Waves($units, $plain))->wave($seed, $n);
        $twisted = (new Waves($units, $only))->wave($seed, $n);
        expect($twisted['mutator'])->toBe($id);
        $m = $only->d['mutators'][$id];
        $sum = fn (array $w, string $k) => array_sum(array_column($w['enemies'], $k));
        if (isset($m['count_pct'])) {
            expect(count($twisted['enemies']))->toBe(intdiv((5 + $n) * $m['count_pct'], 100));
        }
        if (isset($m['armor'])) {
            expect($sum($twisted, 'armor'))->toBeGreaterThan($sum($base, 'armor'));
        }
        if (isset($m['move_pct']) && $m['move_pct'] < 100) {
            expect($sum($twisted, 'move'))->toBeLessThan($sum($base, 'move'));
        }
        if (isset($m['bounty_pct']) && $m['bounty_pct'] > 100 && ! isset($m['count_pct'])) {
            expect($sum($twisted, 'bounty'))->toBeGreaterThan($sum($base, 'bounty'));
        }
    }
});

it('has skirmishers vault barricades from the wave the rules name, and walk the maze before', function () {
    $rules = SiegeRules::default();
    $units = UnitRegistry::default();
    $leapers = fn (int $n) => collect((new Waves($units, $rules))->wave(3, $n)['enemies'])->where('kind', 'leap')->count();
    expect(collect(range(1, 5))->sum($leapers))->toBe(0)->and(collect(range(6, 20))->sum($leapers))->toBeGreaterThan(0);
    // a barricade wall across the way costs a walker the long way round, and a leaper nothing
    $map = new SiegeMap($rules->radius());
    $core = SiegeMap::core();
    $edges = [];
    foreach ($core->neighbors() as $n) {
        $edges[Board::edgeKey($core, $n)] = true;
    }
    $walk = WaveSim::run($map, [], [], [], [twistFoe(0, 100, 'walk')], 4, 0, $edges);
    $leap = WaveSim::run($map, [], [], [], [twistFoe(0, 100, 'leap')], 4, 0, $edges);
    expect($leap['leaked'])->toBe(1)->and($leap['enemies'][0]['end'][1])->toBe('leaked');
    expect($walk['enemies'][0]['steps'])->not->toBeEmpty();
});

it('aims a shooter by its setting', function () {
    $map = new SiegeMap(6);
    $weak = twistFoe(0, 50);
    $strong = twistFoe(1, 900);
    $run = fn (string $mode) => WaveSim::run($map, [], [['hex' => '5,-3', 'damage' => 30, 'range' => 6, 'every' => 100, 'perk' => null, 'champion' => false, 'target' => $mode]], [], [$weak, $strong], 0, 0, [], [], null)['shots'][0][2];
    expect($run('strongest'))->toBe(1)->and($run('weakest'))->toBe(0);
    $fly = [twistFoe(0, 500, 'walk'), twistFoe(1, 500, 'fly')];
    $flyers = WaveSim::run($map, [], [['hex' => '5,-3', 'damage' => 30, 'range' => 6, 'every' => 100, 'perk' => null, 'champion' => false, 'target' => 'flyers']], [], $fly, 0)['shots'][0][2];
    expect($flyers)->toBe(1);
});

it('lets a player set a shooter and the Champion aiming, saves it, and refuses the wrong things', function () {
    $e = new SiegeEngine(5, 'warden', UnitRegistry::default(), SiegeRules::default());
    $e->gold = 100;
    $e->act(1, ['type' => 'build', 'kind' => 'tower', 'hex' => '3,0']);
    $e->act(1, ['type' => 'build', 'kind' => 'depot', 'hex' => '2,1']);
    $e->act(1, ['type' => 'set_target', 'hex' => '3,0', 'mode' => 'strongest']);
    expect($e->defenders()[0]['target'])->toBe('strongest');
    expect(fn () => $e->act(1, ['type' => 'set_target', 'hex' => '3,0', 'mode' => 'nonsense']))->toThrow(RuleViolation::class);
    expect(fn () => $e->act(1, ['type' => 'set_target', 'hex' => '2,1', 'mode' => 'last']))->toThrow(RuleViolation::class, 'nothing there that shoots');
    $again = SiegeEngine::fromArray($e->toArray(), UnitRegistry::default());
    expect($again->defenders()[0]['target'])->toBe('strongest');
    $e->act(1, ['type' => 'set_target', 'hex' => '3,0', 'mode' => 'first']);
    expect($e->defenders()[0]['target'])->toBe('first')->and($e->targets)->toBe([]);
    $e->act(1, ['type' => 'place', 'hex' => '4,0']);
    $e->act(1, ['type' => 'set_target', 'hex' => '4,0', 'mode' => 'last']);
    expect($e->targets)->toBe(['champion' => 'last']);
    // a game saved before this has no targets
    $old = $e->toArray();
    unset($old['targets']);
    expect(SiegeEngine::fromArray($old, UnitRegistry::default())->targets)->toBe([]);
});

it('credits the damage each kind of shooter dealt, and writes up every wave', function () {
    $e = new SiegeEngine(5, 'warden', UnitRegistry::default(), SiegeRules::default()->with(['lives' => 100000]));
    $e->gold = 500;
    $e->act(1, ['type' => 'place', 'hex' => '3,0']);
    $e->act(1, ['type' => 'build', 'kind' => 'tower', 'hex' => '2,1']);
    $e->act(1, ['type' => 'build', 'kind' => 'tower', 'hex' => '4,-1']);
    $e->act(1, ['type' => 'build', 'kind' => 'frost', 'hex' => '3,-2']);
    foreach (range(1, 3) as $i) {
        $e->lives = 100000;
        $e->act(1, ['type' => 'start_wave']);
    }
    expect($e->history)->toHaveCount(3)->and($e->history[0]['wave'])->toBe(1)->and(array_sum($e->credit))->toBeGreaterThan(0);
    expect(array_keys($e->credit))->each->toBeIn(['champion', 'tower', 'frost']);
    $again = SiegeEngine::fromArray($e->toArray(), UnitRegistry::default());
    expect($again->credit)->toBe($e->credit)->and($again->history)->toBe($e->history);
});
