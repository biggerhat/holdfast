<?php

use App\Game\Gauntlet\UnitRegistry;
use App\Game\Siege\SiegeEngine;
use App\Game\Siege\SiegeMap;
use App\Game\Siege\SiegeRules;
use App\Game\Siege\WaveSim;

function towerFoe(int $id): array
{
    return ['id' => $id, 'unit' => 'x', 'name' => 'x', 'tier' => 1, 'hp' => 2000, 'armor' => 0, 'move' => 6, 'lane' => 0, 'boss' => false, 'bounty' => 1, 'kind' => 'walk', 'perk' => null];
}

function towerAt(string $perk, int $damage = 30): array
{
    return [['hex' => '5,-3', 'damage' => $damage, 'range' => 6, 'every' => 10, 'perk' => $perk ?: null, 'champion' => false]];
}

it('builds the new towers for their price, upgrades them, and has them shoot with their perk', function () {
    $e = new SiegeEngine(3, 'marksman', UnitRegistry::default(), SiegeRules::default());
    $e->gold = 200;
    foreach (['frost' => '2,0', 'mortar' => '3,0', 'arc' => '4,-1'] as $kind => $hex) {
        $price = (int) $e->rules()->level($kind, 1)['cost'];
        $before = $e->gold;
        $e->act(1, ['type' => 'build', 'kind' => $kind, 'hex' => $hex]);
        expect($e->gold)->toBe($before - $price)->and($e->rules()->maxLevel($kind))->toBe(3);
        $e->act(1, ['type' => 'upgrade', 'hex' => $hex]);
    }
    $perks = collect($e->defenders())->pluck('perk')->sort()->values()->all();
    expect($perks)->toBe(['blast', 'chain', 'slow']);
});

it('slows what a Frost Tower hits, so the wave takes longer to get through', function () {
    $foes = [towerFoe(0), towerFoe(1)];
    $plain = WaveSim::run(new SiegeMap(6), [], towerAt(''), [], $foes, 4);
    $frost = WaveSim::run(new SiegeMap(6), [], towerAt('slow'), [], $foes, 4);
    expect($frost['ticks'])->toBeGreaterThan($plain['ticks']);
});

it('has a Mortar hit the enemies bunched beside its target and a lone enemy only once', function () {
    $near = WaveSim::run(new SiegeMap(6), [], towerAt('blast'), [], [towerFoe(0), towerFoe(1), towerFoe(2)], 1);
    expect(max(array_count_values(array_column($near['shots'], 0))))->toBeGreaterThan(1);
    $alone = WaveSim::run(new SiegeMap(6), [], towerAt('blast'), [], [towerFoe(0)], 1);
    expect(max(array_count_values(array_column($alone['shots'], 0))))->toBe(1);
});
