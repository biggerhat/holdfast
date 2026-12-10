<?php

use App\Game\Gauntlet\UnitRegistry;

function regUnit(array $over = []): array
{
    return array_replace_recursive([
        'id' => 'u', 'name' => 'U', 'theme' => 'warden', 'tier' => 1, 'traits' => [],
        'stats' => ['hp' => 100, 'attack' => 10, 'range' => 1, 'attack_interval' => 10, 'move_interval' => 5],
    ], $over);
}

it('loads the shipped units and traits', function () {
    $registry = UnitRegistry::default();

    expect($registry->units())->not->toBeEmpty()->and($registry->traits())->not->toBeEmpty();
});

it('gives every shipped unit a real Commander as its theme and every trait a carrier', function () {
    $champions = array_column(json_decode(file_get_contents(dirname(__DIR__, 3).'/resources/game/components.json'), true)['champions'], 'id');
    $registry = UnitRegistry::default();
    $used = [];

    foreach ($registry->units() as $unit) {
        expect($champions)->toContain($unit['theme']);
        array_push($used, ...$unit['traits']);
    }

    expect(array_diff(array_keys($registry->traits()), $used))->toBe([]);
});

it('refuses bad data', function (array $units, array $traits = []) {
    UnitRegistry::fromArray($units, $traits);
})->throws(InvalidArgumentException::class)->with([
    'duplicate id' => [[regUnit(), regUnit()]],
    'tier out of range' => [[regUnit(['tier' => 6])]],
    'fractional stat' => [[regUnit(['stats' => ['hp' => 10.5]])]],
    'unknown trait' => [[regUnit(['traits' => ['nope']])]],
    'energy without an ability' => [[regUnit(['energy' => ['max' => 10, 'start' => 0, 'per_attack' => 5]])]],
    'unknown effect' => [[regUnit(['energy' => ['max' => 10, 'start' => 0, 'per_attack' => 5], 'ability' => ['name' => 'x', 'text' => '', 'effects' => [['type' => 'explode', 'to' => 'target', 'amount' => 1]]]])]],
    'trait tiers that do not rise' => [[], [['id' => 't', 'kind' => 'role', 'tiers' => [['count' => 4, 'buffs' => []], ['count' => 2, 'buffs' => []]]]]],
    'unknown buff' => [[], [['id' => 't', 'kind' => 'role', 'tiers' => [['count' => 2, 'buffs' => ['luck' => 5]]]]]],
]);

it('has a full roster: four units for each Commander, spread over the tiers', function () {
    $units = array_values(UnitRegistry::default()->units());

    expect($units)->toHaveCount(32);
    foreach (array_count_values(array_column($units, 'theme')) as $theme => $count) {
        expect($count)->toBe(4, $theme);
    }
    $tiers = array_count_values(array_column($units, 'tier'));
    ksort($tiers);
    expect($tiers)->toBe([1 => 8, 2 => 8, 3 => 8, 4 => 6, 5 => 2]);
    // a theme's own trait reaches its second tier only with four of its units
    foreach (['siege', 'hunter', 'shade', 'control', 'roots', 'swarm', 'undying', 'flight'] as $trait) {
        expect(UnitRegistry::default()->trait($trait)['tiers'])->toHaveCount(2);
        expect(count(array_filter($units, fn ($u) => in_array($trait, $u['traits'], true))))->toBe(4, $trait);
    }
});
