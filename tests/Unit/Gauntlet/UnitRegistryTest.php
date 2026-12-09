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
    'mana without an ability' => [[regUnit(['mana' => ['max' => 10, 'start' => 0, 'per_attack' => 5]])]],
    'unknown effect' => [[regUnit(['mana' => ['max' => 10, 'start' => 0, 'per_attack' => 5], 'ability' => ['name' => 'x', 'text' => '', 'effects' => [['type' => 'explode', 'to' => 'target', 'amount' => 1]]]])]],
    'trait tiers that do not rise' => [[], [['id' => 't', 'kind' => 'role', 'tiers' => [['count' => 4, 'buffs' => []], ['count' => 2, 'buffs' => []]]]]],
    'unknown buff' => [[], [['id' => 't', 'kind' => 'role', 'tiers' => [['count' => 2, 'buffs' => ['luck' => 5]]]]]],
]);
