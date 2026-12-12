<?php

use App\Game\Gauntlet\Battle\Arena;
use App\Game\Gauntlet\Battle\Battle;
use App\Game\Gauntlet\Run\UnitLedger;

it('credits damage, healing, shields, kills and ultimates to the kind that did them, and summons to their caller', function () {
    $setup = [
        ['id' => 1, 'side' => 'a', 'unit' => 'keeper', 'star' => 2],
        ['id' => 2, 'side' => 'a', 'unit' => 'medic', 'star' => 1],
        ['id' => 6, 'side' => 'a', 'unit' => 'keeper', 'star' => 1],
        ['id' => 3, 'side' => 'b', 'unit' => 'foe'],
    ];
    $events = [
        ['type' => 'cast', 'id' => 1],
        ['type' => 'spawn', 'id' => 4, 'side' => 'a', 'unit' => 'drone', 'from' => 1],
        ['type' => 'spawn', 'id' => 5, 'side' => 'a', 'unit' => 'drone', 'from' => 4],
        ['type' => 'damage', 'from' => 1, 'id' => 3, 'amount' => 30, 'absorbed' => 0],
        ['type' => 'damage', 'from' => 5, 'id' => 3, 'amount' => 20, 'absorbed' => 0],
        ['type' => 'damage', 'from' => 3, 'id' => 2, 'amount' => 15, 'absorbed' => 0],
        ['type' => 'damage', 'from' => 3, 'id' => 4, 'amount' => 99, 'absorbed' => 0],
        ['type' => 'heal', 'id' => 1, 'from' => 2, 'amount' => 12, 'hp' => 1],
        ['type' => 'heal', 'id' => 2, 'amount' => 3, 'hp' => 1],
        ['type' => 'heal', 'id' => 2, 'amount' => 50, 'hp' => 1, 'revive' => true],
        ['type' => 'ward', 'id' => 1, 'from' => 2, 'amount' => 70, 'ward' => 70],
        ['type' => 'damage', 'from' => 3, 'id' => 1, 'amount' => 0, 'absorbed' => 7],
        ['type' => 'death', 'id' => 3, 'by' => 5],
        ['type' => 'death', 'id' => 4],
        ['type' => 'death', 'id' => 2, 'by' => 3],
    ];

    $fight = UnitLedger::fromFight($setup, $events);

    expect(array_keys($fight))->toBe(['keeper:2', 'medic:1', 'keeper:1'])
        ->and($fight['keeper:1']['fights'])->toBe(1)->and($fight['keeper:1']['damage'])->toBe(0)
        ->and($fight['keeper:2'])->toBe(['fights' => 1, 'damage' => 50, 'taken' => 0, 'healing' => 0, 'shielding' => 0, 'kills' => 1, 'casts' => 1, 'deaths' => 0])
        ->and($fight['medic:1'])->toBe(['fights' => 1, 'damage' => 0, 'taken' => 15, 'healing' => 15, 'shielding' => 7, 'kills' => 0, 'casts' => 0, 'deaths' => 1]);

    $total = UnitLedger::add(UnitLedger::add([], $fight), $fight);
    expect($total['keeper:2']['damage'])->toBe(100)->and($total['keeper:2']['fights'])->toBe(2);
});

it('reads a real fight: every point of damage is credited, and summons count for the caller', function () {
    $reg = registryOf([
        unitDef('keeper', ['stats' => ['hp' => 400, 'attack' => 5, 'range' => 1], 'energy' => ['max' => 10, 'start' => 10, 'per_attack' => 0], 'ability' => ['name' => 'Deploy', 'text' => 'x', 'effects' => [
            ['type' => 'summon', 'to' => 'self', 'kind' => 'drone', 'count' => 2, 'hp' => 100, 'attack' => 20, 'range' => 3, 'attack_interval' => 10, 'move_interval' => 5, 'armor' => 0, 'lifetime' => 0],
        ]]]),
        unitDef('wall', ['stats' => ['hp' => 3000, 'attack' => 1, 'range' => 1]]),
    ]);
    $r = Battle::run(Arena::standard(), [put('keeper', '0,1')], [put('wall', '0,-1')], $reg);
    $fight = UnitLedger::fromFight($r->setup, $r->events);

    $dealtByA = collect(ofType($r->events, 'damage'))->filter(fn ($e) => ($e['from'] ?? null) !== 1 && ($e['from'] ?? null) !== null && $e['id'] === 2)->sum('amount');
    $all = collect(ofType($r->events, 'damage'))->filter(fn ($e) => $e['id'] === 2)->sum('amount');
    expect(array_keys($fight))->toBe(['keeper:1'])
        ->and($fight['keeper:1']['damage'])->toBe($all)
        ->and($dealtByA)->toBeGreaterThan(0)
        ->and($fight['keeper:1']['casts'])->toBeGreaterThan(0);
});
