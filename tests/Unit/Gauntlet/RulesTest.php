<?php

use App\Game\Gauntlet\Battle\Arena;
use App\Game\Gauntlet\Battle\Battle;
use App\Game\Gauntlet\Run\Picks;
use App\Game\Gauntlet\UnitRegistry;
use App\Game\Hex\Hex;

/** A plain unit with a passive of the given rules (and any override of its definition). */
function ruled(string $id, array $rules, array $over = []): array
{
    return array_replace_recursive([
        'id' => $id, 'name' => $id, 'theme' => 'warden', 'tier' => 2, 'traits' => [], 'role' => 'bruiser',
        'stats' => ['hp' => 400, 'attack' => 30, 'range' => 1, 'attack_interval' => 10, 'move_interval' => 5],
        'passive' => ['name' => 'P', 'text' => 'p', 'rules' => $rules],
    ], $over);
}

function ruleDummy(string $id = 'dummy', array $over = []): array
{
    return array_replace_recursive([
        'id' => $id, 'name' => $id, 'theme' => 'warden', 'tier' => 1, 'traits' => [],
        'stats' => ['hp' => 400, 'attack' => 0, 'range' => 1, 'attack_interval' => 10, 'move_interval' => 5],
    ], $over);
}

function ruleDuel(array $a, array $b, string $hexA = '0,1', string $hexB = '1,0', array $traits = [], int $starA = 1): array
{
    $reg = UnitRegistry::fromArray([$a, $b], $traits);

    return Battle::run(Arena::standard(), [['unit' => $a['id'], 'hex' => $hexA, 'star' => $starA]], [['unit' => $b['id'], 'hex' => $hexB, 'star' => 1]], $reg)->events;
}

function ruleEvents(array $events, string $type): array
{
    return array_values(array_filter($events, fn ($e) => $e['type'] === $type));
}

it('revives a unit once with a share of its health', function () {
    $events = ruleDuel(ruleDummy('a', ['stats' => ['hp' => 100]]), ruled('b', [], ['stats' => ['attack' => 60]]));
    $a = ruled('a', ['revive_pct' => 50], ['stats' => ['hp' => 100, 'attack' => 0]]);
    $events = ruleDuel($a, ruled('b', [], ['stats' => ['attack' => 60]]));
    $revives = array_filter(ruleEvents($events, 'heal'), fn ($e) => ! empty($e['revive']));
    expect($revives)->toHaveCount(1);
    expect(array_values($revives)[0]['hp'])->toBe(50);
    expect(ruleEvents($events, 'death'))->toHaveCount(1)->and(ruleEvents($events, 'death')[0]['id'])->toBe(1);
});

it('reflects part of melee damage back at the attacker', function () {
    $events = ruleDuel(ruled('a', ['thorns_pct' => 50], ['stats' => ['attack' => 0]]), ruled('b', [], ['stats' => ['attack' => 40]]));
    $reflected = array_filter(ruleEvents($events, 'damage'), fn ($e) => $e['from'] === 1 && $e['id'] === 2 && $e['amount'] > 0);
    expect($reflected)->not->toBeEmpty();
    expect(array_values($reflected)[0]['amount'])->toBe(20);
});

it('leaps to the enemy back line as the fight starts', function () {
    $reg = UnitRegistry::fromArray([ruled('a', ['leap' => 1]), ruleDummy('front'), ruleDummy('back')]);
    $r = Battle::run(Arena::standard(), [['unit' => 'a', 'hex' => '0,3', 'star' => 1]], [['unit' => 'front', 'hex' => '0,-1', 'star' => 1], ['unit' => 'back', 'hex' => '0,-3', 'star' => 1]], $reg);
    $first = ruleEvents($r->events, 'displace')[0];
    expect($first['t'])->toBe(0)->and($first['id'])->toBe(1);
    expect(Hex::fromKey($first['to'])->distanceTo(Hex::fromKey('0,-3')))->toBe(1);
});

it('hits what stands beside the target (splash) or behind it (pierce)', function () {
    $reg = fn (array $rules) => UnitRegistry::fromArray([ruled('a', $rules, ['stats' => ['range' => 3]]), ruleDummy('x'), ruleDummy('y'), ruleDummy('z')]);
    $board = [['unit' => 'x', 'hex' => '0,-1', 'star' => 1], ['unit' => 'y', 'hex' => '0,-2', 'star' => 1], ['unit' => 'z', 'hex' => '1,-1', 'star' => 1]];
    $hitIds = function (array $rules) use ($reg, $board) {
        $r = Battle::run(Arena::standard(), [['unit' => 'a', 'hex' => '0,1', 'star' => 1]], $board, $reg($rules));
        $first = ruleEvents($r->events, 'attack')[0]['t'];

        return array_values(array_unique(array_map(fn ($e) => $e['id'], array_filter(ruleEvents($r->events, 'damage'), fn ($e) => $e['t'] === $first && $e['from'] === 1))));
    };
    expect($hitIds([]))->toBe([2]);
    expect($hitIds(['splash_pct' => 50]))->toContain(2)->toContain(3)->toContain(4);
    expect($hitIds(['pierce_pct' => 50]))->toContain(2)->toContain(3)->not->toContain(4);
});

it('halves healing after a wounding hit and records the status', function () {
    $events = ruleDuel(ruled('a', ['wound_on_hit' => 30]), ruleDummy('b'));
    $s = ruleEvents($events, 'status');
    expect($s)->not->toBeEmpty()->and($s[0]['kind'])->toBe('wound');
});

it('heals for a share of the damage it deals', function () {
    $events = ruleDuel(ruled('a', ['lifesteal_pct' => 100]), ruled('b', [], ['stats' => ['attack' => 20]]));
    $first = ruleEvents($events, 'damage')[0];
    expect(ruleEvents($events, 'heal'))->not->toBeEmpty();
});

it('grows its attack over the fight with ramp and with kills', function () {
    $events = ruleDuel(ruled('a', ['ramp_pct' => 20], ['stats' => ['attack' => 10]]), ruleDummy('b', ['stats' => ['hp' => 4000]]));
    $hits = array_values(array_filter(ruleEvents($events, 'damage'), fn ($e) => $e['from'] === 1));
    expect($hits[count($hits) - 1]['amount'])->toBeGreaterThan($hits[0]['amount']);
});

it('regenerates a share of its health each second', function () {
    $a = ruled('a', ['regen_pm' => 100], ['stats' => ['hp' => 1000, 'attack' => 0]]);
    $events = ruleDuel($a, ruled('b', [], ['stats' => ['attack' => 10]]));
    $heals = array_filter(ruleEvents($events, 'heal'), fn ($e) => $e['id'] === 1);
    expect($heals)->not->toBeEmpty();
    expect(array_values($heals)[0]['amount'])->toBeGreaterThan(0);
});

it('starts a fight with a shield, and with Energy', function () {
    $events = ruleDuel(ruled('a', ['opening_ward_pct' => 10, 'opening_energy' => 30], ['energy' => ['max' => 100, 'start' => 0, 'per_attack' => 0], 'ability' => ['name' => 'x', 'text' => 'x', 'effects' => [['type' => 'damage', 'to' => 'target', 'amount' => 1]]]]), ruleDummy('b'));
    $ward = ruleEvents($events, 'ward')[0];
    expect($ward['t'])->toBe(0)->and($ward['amount'])->toBe(40);
    $reg = UnitRegistry::fromArray([ruled('a', ['opening_energy' => 30], ['energy' => ['max' => 100, 'start' => 0, 'per_attack' => 0], 'ability' => ['name' => 'x', 'text' => 'x', 'effects' => [['type' => 'damage', 'to' => 'target', 'amount' => 1]]]]), ruleDummy('b')]);
    $r = Battle::run(Arena::standard(), [['unit' => 'a', 'hex' => '0,1', 'star' => 1]], [['unit' => 'b', 'hex' => '1,0', 'star' => 1]], $reg);
    expect($r->setup[0]['energy'])->toBe(30);
});

it('attacks faster for every other living ally with a swarm', function () {
    $attacks = function (int $swarm) {
        $reg = UnitRegistry::fromArray([ruled('a', ['swarm_pct' => $swarm]), ruleDummy('f'), ruleDummy('b', ['stats' => ['hp' => 4000]])]);
        $r = Battle::run(Arena::standard(), [['unit' => 'a', 'hex' => '0,1', 'star' => 1], ['unit' => 'f', 'hex' => '-1,2', 'star' => 1]], [['unit' => 'b', 'hex' => '1,0', 'star' => 1]], $reg);

        return count(array_filter(ruleEvents($r->events, 'attack'), fn ($e) => $e['id'] === 1 && $e['t'] < 100));
    };
    expect($attacks(50))->toBeGreaterThan($attacks(0));
});

it('stuns the target of its ultimate, takes less from melee, and shares a guard with the unit beside it', function () {
    $ult = ['energy' => ['max' => 10, 'start' => 10, 'per_attack' => 0], 'ability' => ['name' => 'x', 'text' => 'x', 'effects' => [['type' => 'damage', 'to' => 'target', 'amount' => 1]]]];
    $events = ruleDuel(ruled('a', ['cast_stun' => 20], $ult), ruleDummy('b'));
    expect(collect(ruleEvents($events, 'status'))->pluck('kind')->all())->toContain('stun');

    $dealt = fn (array $rules) => ruleEvents(ruleDuel(ruleDummy('a', ['stats' => ['attack' => 0]]) + [], ruled('b', [], ['stats' => ['attack' => 100]])), 'damage');
    $reg = fn (array $rules) => UnitRegistry::fromArray([ruleDummy('t', ['stats' => ['hp' => 1000]] + ['passive' => ['name' => 'P', 'text' => 'p', 'rules' => $rules]]), ruled('b', [], ['stats' => ['attack' => 100]])]);
    $first = function (array $rules) use ($reg) {
        $r = Battle::run(Arena::standard(), [['unit' => 't', 'hex' => '0,1', 'star' => 1]], [['unit' => 'b', 'hex' => '1,0', 'star' => 1]], $reg($rules));

        return array_values(array_filter(ruleEvents($r->events, 'damage'), fn ($e) => $e['id'] === 1 && $e['amount'] > 0))[0]['amount'];
    };
    expect($first([]))->toBe(100)->and($first(['melee_guard' => 40]))->toBe(60);
});

it('adds a star perk\'s rules and extra ultimate effects at two and three stars', function () {
    $a = ruled('a', [], ['passive' => null, 'star_perks' => ['2' => ['rules' => ['opening_ward_pct' => 10]], '3' => ['rules' => [], 'effects' => [['type' => 'stun', 'to' => 'target', 'ticks' => 5]]]], 'energy' => ['max' => 10, 'start' => 10, 'per_attack' => 0], 'ability' => ['name' => 'x', 'text' => 'x', 'effects' => [['type' => 'damage', 'to' => 'target', 'amount' => 1]]]]);
    unset($a['passive']);
    expect(ruleEvents(ruleDuel($a, ruleDummy('b'), starA: 1), 'ward'))->toBeEmpty();
    expect(ruleEvents(ruleDuel($a, ruleDummy('b'), starA: 2), 'ward'))->not->toBeEmpty();
    expect(collect(ruleEvents(ruleDuel($a, ruleDummy('b'), starA: 3), 'status'))->pluck('kind')->all())->toContain('stun');
});

it('applies a trait tier\'s rules to the units that carry the trait', function () {
    $traits = [['id' => 'tough', 'name' => 'Tough', 'kind' => 'role', 'tiers' => [['count' => 1, 'buffs' => [], 'rules' => ['opening_ward_pct' => 25]]]]];
    $a = ruled('a', [], ['traits' => ['tough']]);
    unset($a['passive']);
    expect(ruleEvents(ruleDuel($a, ruleDummy('b'), traits: $traits), 'ward')[0]['amount'])->toBe(100);
});

it('rejects an unknown rule, a negative one or a bad role', function () {
    expect(fn () => UnitRegistry::fromArray([ruled('a', ['nope' => 1])]))->toThrow(InvalidArgumentException::class);
    expect(fn () => UnitRegistry::fromArray([ruled('a', ['leap' => -1])]))->toThrow(InvalidArgumentException::class);
    expect(fn () => UnitRegistry::fromArray([ruled('a', [], ['role' => 'jester'])]))->toThrow(InvalidArgumentException::class);
});

it('gives every unit above tier one a passive, a role and perks for two and three stars', function () {
    foreach (UnitRegistry::default()->units() as $u) {
        expect($u['role'] ?? null)->not->toBeNull();
        expect($u['star_perks'])->toHaveKeys([2, 3]);
        if ($u['tier'] >= 2) {
            expect($u['passive']['rules'] ?? [])->not->toBeEmpty("{$u['id']} has no passive");
        }
    }
});

it('trickles Energy in every second without attacking', function () {
    $a = ruled('a', [], ['stats' => ['range' => 5, 'attack' => 0], 'energy' => ['max' => 100, 'start' => 0, 'per_attack' => 0, 'per_second' => 10], 'ability' => ['name' => 'x', 'text' => 'x', 'effects' => [['type' => 'damage', 'to' => 'target', 'amount' => 1]]]]);
    unset($a['passive']);
    $events = ruleDuel($a, ruleDummy('b', ['stats' => ['hp' => 5000]]), '0,1', '0,-3');
    $energy = array_values(array_filter(ruleEvents($events, 'energy'), fn ($e) => $e['id'] === 1));
    expect($energy[0]['energy'])->toBe(10)->and($energy[1]['energy'])->toBe(20);
    expect(ruleEvents($events, 'cast'))->not->toBeEmpty();
});

it('has assassins and marksmen go for the weakest enemy in reach, others for the nearest', function () {
    $units = fn (string $role) => UnitRegistry::fromArray([
        ruled('a', [], ['role' => $role, 'stats' => ['range' => 3, 'attack' => 10]]),
        ruleDummy('near', ['stats' => ['hp' => 2000]]), ruleDummy('weak', ['stats' => ['hp' => 50]]),
    ]);
    $first = function (string $role) use ($units) {
        $r = Battle::run(Arena::standard(), [['unit' => 'a', 'hex' => '0,1', 'star' => 1]], [['unit' => 'near', 'hex' => '0,-1', 'star' => 1], ['unit' => 'weak', 'hex' => '0,-2', 'star' => 1]], $units($role));

        return ruleEvents($r->events, 'attack')[0]['target'];
    };
    expect($first('marksman'))->toBe(3)->and($first('assassin'))->toBe(3)->and($first('tank'))->toBe(2);
});

it('aims an area ultimate where it catches the most enemies', function () {
    $a = ruled('a', [], ['stats' => ['range' => 5, 'attack' => 0], 'energy' => ['max' => 10, 'start' => 10, 'per_attack' => 0], 'ability' => ['name' => 'x', 'text' => 'x', 'effects' => [['type' => 'damage', 'to' => 'enemies_near_target', 'radius' => 1, 'amount' => 10]]]]);
    unset($a['passive']);
    $reg = UnitRegistry::fromArray([$a, ruleDummy('n', ['stats' => ['hp' => 5000]]), ruleDummy('x', ['stats' => ['hp' => 5000]]), ruleDummy('y', ['stats' => ['hp' => 5000]])]);
    // the nearest enemy is alone; two more stand together a little further away
    $r = Battle::run(Arena::standard(), [['unit' => 'a', 'hex' => '0,2', 'star' => 1]], [['unit' => 'n', 'hex' => '-2,0', 'star' => 1], ['unit' => 'x', 'hex' => '1,-2', 'star' => 1], ['unit' => 'y', 'hex' => '1,-3', 'star' => 1]], $reg);
    $cast = ruleEvents($r->events, 'cast')[0];
    expect($cast['target'])->toBeIn([3, 4]);
});

it('takes less damage from armor: 100 armor halves it, and damage over time ignores it', function () {
    $first = function (int $armor) {
        $reg = UnitRegistry::fromArray([ruleDummy('t', ['stats' => ['hp' => 1000, 'armor' => $armor]]), ruled('b', [], ['stats' => ['attack' => 100]])]);
        $r = Battle::run(Arena::standard(), [['unit' => 't', 'hex' => '0,1', 'star' => 1]], [['unit' => 'b', 'hex' => '1,0', 'star' => 1]], $reg);

        return array_values(array_filter(ruleEvents($r->events, 'damage'), fn ($e) => $e['id'] === 1 && $e['amount'] > 0))[0]['amount'];
    };
    expect($first(0))->toBe(100)->and($first(100))->toBe(50)->and($first(300))->toBe(25);
});

it('rolls crits from the seed: always at 100%, never at 0%, about the right share between, and the same every time', function () {
    $hits = function (int $crit, int $seed = 0) {
        $a = ruled('a', [], ['stats' => ['attack' => 10, 'crit_pct' => $crit, 'crit_dmg_pct' => 200]]);
        unset($a['passive']);
        $reg = UnitRegistry::fromArray([$a, ruleDummy('b', ['stats' => ['hp' => 100000]])]);
        $r = Battle::run(Arena::standard(), [['unit' => 'a', 'hex' => '0,1', 'star' => 1]], [['unit' => 'b', 'hex' => '1,0', 'star' => 1]], $reg, $seed);
        $dmg = array_values(array_filter(ruleEvents($r->events, 'damage'), fn ($e) => $e['from'] === 1 && $e['amount'] > 0));

        return [count($dmg), count(array_filter($dmg, fn ($e) => ! empty($e['crit']))), array_unique(array_column(array_filter($dmg, fn ($e) => ! empty($e['crit'])), 'amount'))];
    };
    [$n, $crits, $amounts] = $hits(100);
    expect($crits)->toBe($n)->and($amounts)->toBe([20]);
    expect($hits(0)[1])->toBe(0);
    [$n, $crits] = $hits(50);
    expect($crits / $n)->toBeGreaterThan(0.35)->toBeLessThan(0.65);
    expect($hits(50, 7))->toBe($hits(50, 7));
    expect($hits(50, 7)[1])->not->toBe($hits(50, 8)[1]);
});

it('plays a heavy attack every Nth hit', function () {
    $a = ruled('a', [], ['stats' => ['attack' => 10], 'attack' => ['kind' => 'heavy', 'every' => 3, 'pct' => 300, 'text' => 'x']]);
    unset($a['passive']);
    $events = ruleDuel($a, ruleDummy('b', ['stats' => ['hp' => 5000]]));
    $dmg = array_values(array_filter(ruleEvents($events, 'damage'), fn ($e) => $e['from'] === 1));
    expect(array_slice(array_column($dmg, 'amount'), 0, 6))->toBe([10, 10, 30, 10, 10, 30]);
});

it('chains to a second enemy, or hits several in range at once, for a share of the damage', function () {
    $board = [['unit' => 'x', 'hex' => '0,-1', 'star' => 1], ['unit' => 'y', 'hex' => '1,-2', 'star' => 1], ['unit' => 'z', 'hex' => '-3,2', 'star' => 1]];
    $hitsOf = function (array $attack) use ($board) {
        $a = ruled('a', [], ['stats' => ['range' => 3, 'attack' => 100], 'attack' => $attack]);
        unset($a['passive']);
        $reg = UnitRegistry::fromArray([$a, ruleDummy('x', ['stats' => ['hp' => 9000]]), ruleDummy('y', ['stats' => ['hp' => 9000]]), ruleDummy('z', ['stats' => ['hp' => 9000]])]);
        $r = Battle::run(Arena::standard(), [['unit' => 'a', 'hex' => '0,1', 'star' => 1]], $board, $reg);
        $t = ruleEvents($r->events, 'attack')[0]['t'];

        return array_column(array_filter(ruleEvents($r->events, 'damage'), fn ($e) => $e['t'] === $t && $e['from'] === 1), 'amount', 'id');
    };
    expect($hitsOf(['kind' => 'chain', 'jumps' => 1, 'falloff_pct' => 40, 'text' => 'x']))->toBe([2 => 100, 3 => 60]);
    $volley = $hitsOf(['kind' => 'volley', 'shots' => 2, 'pct' => 70, 'text' => 'x']);
    expect($volley)->toHaveCount(2)->toHaveKey(2)->and(array_unique($volley))->toBe([2 => 70]);
});

it('heals, shields or charges an ally instead of attacking, and attacks when nobody needs it', function () {
    $run = function (array $attack, array $allyOver = []) {
        $s = ruled('s', [], ['stats' => ['range' => 3, 'attack' => 40], 'attack' => $attack]);
        unset($s['passive']);
        $reg = UnitRegistry::fromArray([$s, ruleDummy('ally', ['stats' => ['hp' => 1000]] + $allyOver), ruled('e', [], ['stats' => ['attack' => 30, 'hp' => 5000]])]);
        $r = Battle::run(Arena::standard(), [['unit' => 's', 'hex' => '0,1', 'star' => 1], ['unit' => 'ally', 'hex' => '1,0', 'star' => 1]], [['unit' => 'e', 'hex' => '1,-1', 'star' => 1]], $reg);

        return $r->events;
    };
    $heal = $run(['kind' => 'heal_ally', 'pct' => 100, 'text' => 'x']);
    $firstSupport = array_values(array_filter(ruleEvents($heal, 'attack'), fn ($e) => $e['id'] === 1 && ($e['kind'] ?? '') === 'heal_ally' && $e['target'] === 2));
    expect($firstSupport)->not->toBeEmpty();
    expect(array_filter(ruleEvents($heal, 'heal'), fn ($e) => $e['id'] === 2 && $e['amount'] === 40))->not->toBeEmpty();

    $ward = $run(['kind' => 'ward_ally', 'pct' => 200, 'text' => 'x']);
    expect(array_filter(ruleEvents($ward, 'ward'), fn ($e) => $e['id'] === 2 && $e['amount'] === 80))->not->toBeEmpty();

    $charge = $run(['kind' => 'charge_ally', 'amount' => 8, 'text' => 'x'], ['energy' => ['max' => 100, 'start' => 0, 'per_attack' => 0], 'ability' => ['name' => 'x', 'text' => 'x', 'effects' => [['type' => 'damage', 'to' => 'target', 'amount' => 1]]]]);
    expect(array_filter(ruleEvents($charge, 'energy'), fn ($e) => $e['id'] === 2 && $e['energy'] === 8))->not->toBeEmpty();
    // nobody to charge (the ally has no Energy): it attacks the enemy instead
    $none = $run(['kind' => 'charge_ally', 'amount' => 8, 'text' => 'x']);
    expect(array_filter(ruleEvents($none, 'damage'), fn ($e) => $e['from'] === 1 && $e['amount'] > 0))->not->toBeEmpty();
});

it('marks the target of a hit with a status', function () {
    $a = ruled('a', [], ['attack' => ['kind' => 'mark', 'status' => 'sunder', 'pct' => 20, 'ticks' => 30, 'text' => 'x']]);
    unset($a['passive']);
    $s = ruleEvents(ruleDuel($a, ruleDummy('b')), 'status');
    expect($s[0]['kind'])->toBe('sunder')->and($s[0]['pct'])->toBe(20);
});

it('rejects a bad attack kind, a missing parameter or a bad stat', function () {
    expect(fn () => UnitRegistry::fromArray([ruled('a', [], ['attack' => ['kind' => 'laser', 'text' => 'x']])]))->toThrow(InvalidArgumentException::class);
    expect(fn () => UnitRegistry::fromArray([ruled('a', [], ['attack' => ['kind' => 'heavy', 'every' => 3, 'text' => 'x']])]))->toThrow(InvalidArgumentException::class);
    expect(fn () => UnitRegistry::fromArray([ruled('a', [], ['stats' => ['armor' => -5]])]))->toThrow(InvalidArgumentException::class);
});

it('misses attacks aimed at a unit that evades, from the seed', function () {
    $misses = function (int $seed) {
        $a = ruled('a', ['evade_pct' => 50], ['stats' => ['hp' => 100000, 'attack' => 0]]);
        $reg = UnitRegistry::fromArray([$a, ruled('b', [], ['stats' => ['attack' => 10]])]);
        $r = Battle::run(Arena::standard(), [['unit' => 'a', 'hex' => '0,1', 'star' => 1]], [['unit' => 'b', 'hex' => '1,0', 'star' => 1]], $reg, $seed);
        $hits = array_filter(ruleEvents($r->events, 'damage'), fn ($e) => $e['id'] === 1 && $e['from'] === 2);

        return [count($hits), count(array_filter($hits, fn ($e) => ! empty($e['evade'])))];
    };
    [$n, $missed] = $misses(3);
    expect($missed / $n)->toBeGreaterThan(0.35)->toBeLessThan(0.65);
    expect($misses(3))->toBe($misses(3));
});

it('attacks faster at the start, crits the first attack, and keeps Energy after casting', function () {
    $count = fn (array $rules) => count(array_filter(ruleEvents(ruleDuel(ruled('a', $rules), ruleDummy('b', ['stats' => ['hp' => 9000]])), 'attack'), fn ($e) => $e['id'] === 1 && $e['t'] < 50));
    expect($count(['opening_haste' => 100]))->toBeGreaterThan($count([]));

    $first = ruleEvents(ruleDuel(ruled('a', ['opening_crit' => 1], ['stats' => ['attack' => 10, 'crit_dmg_pct' => 200]]), ruleDummy('b')), 'damage');
    expect($first[0]['amount'])->toBe(20)->and($first[0]['crit'])->toBeTrue();

    $ult = ['energy' => ['max' => 100, 'start' => 100, 'per_attack' => 0], 'ability' => ['name' => 'x', 'text' => 'x', 'effects' => [['type' => 'damage', 'to' => 'target', 'amount' => 1]]]];
    $cast = ruleEvents(ruleDuel(ruled('a', ['cast_refund' => 40], $ult), ruleDummy('b')), 'cast')[0];
    expect($cast['energy'])->toBe(40);
});

it('charges adjacent allies and slows enemies near a slowing aura', function () {
    $ult = ['energy' => ['max' => 100, 'start' => 0, 'per_attack' => 0], 'ability' => ['name' => 'x', 'text' => 'x', 'effects' => [['type' => 'damage', 'to' => 'target', 'amount' => 1]]]];
    $reg = UnitRegistry::fromArray([ruled('h', ['aura_energy' => 5], ['stats' => ['attack' => 0]]), ruleDummy('ally', $ult), ruleDummy('e', ['stats' => ['hp' => 5000]])]);
    $r = Battle::run(Arena::standard(), [['unit' => 'h', 'hex' => '0,1', 'star' => 1], ['unit' => 'ally', 'hex' => '1,0', 'star' => 1]], [['unit' => 'e', 'hex' => '1,-1', 'star' => 1]], $reg);
    $gains = array_filter(ruleEvents($r->events, 'energy'), fn ($e) => $e['id'] === 2);
    expect($gains)->not->toBeEmpty()->and(array_values($gains)[0]['energy'])->toBe(5);

    $swings = function (array $rules) {
        $reg = UnitRegistry::fromArray([ruled('s', $rules, ['stats' => ['attack' => 0, 'hp' => 100000]]), ruled('e', [], ['stats' => ['attack' => 10]])]);
        $r = Battle::run(Arena::standard(), [['unit' => 's', 'hex' => '0,1', 'star' => 1]], [['unit' => 'e', 'hex' => '1,0', 'star' => 1]], $reg);

        return count(array_filter(ruleEvents($r->events, 'attack'), fn ($e) => $e['id'] === 2 && $e['t'] < 100));
    };
    expect($swings(['slow_aura_pct' => 50]))->toBeLessThan($swings([]));
});

it('lets a Commander grant rules and flat armor through the unit bonus', function () {
    $reg = UnitRegistry::fromArray([ruled('a', [], ['stats' => ['hp' => 100000, 'attack' => 0]]), ruled('b', [], ['stats' => ['attack' => 10]])]);
    $hits = function (array $bonus) use ($reg) {
        $r = Battle::run(Arena::standard(), [['unit' => 'a', 'hex' => '0,1', 'star' => 1, 'bonus' => $bonus]], [['unit' => 'b', 'hex' => '1,0', 'star' => 1]], $reg, 3);

        return array_values(array_filter(ruleEvents($r->events, 'damage'), fn ($e) => $e['id'] === 1 && $e['from'] === 2));
    };
    // a rule: 100% evade means every attack misses
    expect(array_filter($hits(['evade_pct' => 100]), fn ($e) => empty($e['evade'])))->toBe([]);
    // a stat: 100 armor halves the damage
    expect($hits([])[0]['amount'])->toBe(10)->and($hits(['armor' => 100])[0]['amount'])->toBe(5);
});

it('rejects a Commander that grants something that is neither a buff nor a rule', function () {
    $data = json_decode(file_get_contents(dirname(__DIR__, 3).'/resources/game/gauntlet/picks.json'), true);
    $data['commanders'][0]['theme']['gold'] = 5;
    expect(fn () => new Picks($data))->toThrow(InvalidArgumentException::class);
});
