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

    // Veteran is carried by no unit: every unit of two stars has it
    expect(array_values(array_diff(array_keys($registry->traits()), $used)))->toBe([UnitRegistry::VETERAN]);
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

    expect($units)->toHaveCount(38);
    // four units for each Commander, and a few more that bridge two themes (three traits each)
    foreach (array_count_values(array_column($units, 'theme')) as $theme => $count) {
        expect($count)->toBe(match ($theme) {
            'aeronaut' => 6,
            'shade', 'swarmkeeper', 'warden', 'rootwarden' => 5,
            default => 4,
        }, $theme);
    }
    $tiers = array_count_values(array_column($units, 'tier'));
    ksort($tiers);
    expect($tiers)->toBe([1 => 8, 2 => 12, 3 => 10, 4 => 6, 5 => 2]);
    // a theme's own trait reaches its second step with four of its units, and its last (6) only with a relic's "counts as" or more units
    foreach (['siege', 'hunter', 'shade', 'control', 'roots', 'swarm', 'undying', 'flight'] as $trait) {
        expect(array_column(UnitRegistry::default()->trait($trait)['tiers'], 'count'))->toBe([2, 4, 6]);
        expect(count(array_filter($units, fn ($u) => in_array($trait, $u['traits'], true))))->toBeLessThanOrEqual(6)->toBeGreaterThanOrEqual(4);
    }
});
