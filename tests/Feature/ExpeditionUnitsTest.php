<?php

use App\Game\Expedition\UnitAbilities;
use App\Game\Gauntlet\UnitRegistry;
use App\Game\Hex\Hex;
use App\Game\Skirmish\SkirmishEngine;
use App\Game\Skirmish\SkirmishRules;

it('walks round a wall, tile by tile, instead of through it', function () {
    $rules = SkirmishRules::default();
    [$a, $b] = array_map(fn (string $k) => Hex::fromKey($k), explode('|', $rules->d['walls'][0]));
    $stats = ['speed' => 8, 'range' => 1, 'attack' => 3, 'ability' => null];
    $e = SkirmishEngine::withPieces([
        ['seat' => 1, 'id' => 'x', 'name' => 'A', 'hp' => 9, 'max' => 9, 'hex' => $a->key(), 'stats' => $stats],
        ['seat' => 2, 'id' => 'y', 'name' => 'B', 'hp' => 9, 'max' => 9, 'hex' => '4,0', 'stats' => $stats],
    ], $rules);
    $path = $e->walkPath(0, $b);
    expect(count($path))->toBeGreaterThan(1)->and(end($path))->toBe($b->key());
    $at = $a;
    foreach ($path as $key) {
        $next = Hex::fromKey($key);
        expect($at->distanceTo($next))->toBe(1)->and($e->map()->hasWall($at, $next))->toBeFalse();
        $at = $next;
    }
    $e->act(1, ['type' => 'move', 'piece' => 0, 'to' => $b->key()]);
    $move = collect($e->log)->firstWhere('kind', 'move');
    expect($move['path'])->toBe($path)->and($move['n'])->toBe(1);
});

it('numbers the notes so a page that sees only the last few can tell the new ones', function () {
    $e = SkirmishEngine::start([1 => ['warden', 'marksman', 'shade'], 2 => ['graviton', 'revenant', 'rootwarden']]);
    for ($i = 0; $i < 30; $i++) {
        $e->act($e->awaitedSeat(), ['type' => 'end_turn']);
    }
    $ns = array_column($e->log, 'n');
    expect($ns)->toBe(range($ns[0], $ns[0] + count($ns) - 1))->and($ns[0])->toBeGreaterThan(1);
});

it('gives every Gauntlet unit an ability that fits what it does', function () {
    $units = UnitRegistry::default();
    $kinds = [];
    foreach ([...array_values($units->units()), ...array_values($units->beasts())] as $u) {
        $ab = UnitAbilities::for($u);
        if ($ab === null) {
            continue;
        }
        $kinds[$u['id']] = $ab['kind'];
        expect($ab['name'])->toBe($u['ability']['name'])->and($ab['amount'])->toBeGreaterThan(0)->and($ab['range'])->toBeGreaterThan(0)->and($ab['text'])->not->toBe('');
    }
    expect($kinds['ram-frame'])->toBe('dive')->and($kinds['gravity-tech'])->toBe('pull')->and($kinds['siege-crawler'])->toBe('entangle')
        ->and($kinds['thornkeeper'])->toBe('mend')->and($kinds['long-rifle'])->toBe('aimed')->and(count(array_unique($kinds)))->toBeGreaterThanOrEqual(6);
});

it('lets a mender heal a wounded ally, and only a wounded one', function () {
    $stats = ['speed' => 3, 'range' => 1, 'attack' => 2, 'ability' => ['kind' => 'mend', 'name' => 'Mend', 'target' => 'ally', 'range' => 2, 'amount' => 3, 'cooldown' => 2, 'text' => '']];
    $plain = ['speed' => 3, 'range' => 1, 'attack' => 2, 'ability' => null];
    $e = SkirmishEngine::withPieces([
        ['seat' => 1, 'id' => 'm', 'name' => 'Medic', 'hp' => 8, 'max' => 8, 'hex' => '0,0', 'stats' => $stats],
        ['seat' => 1, 'id' => 'f', 'name' => 'Friend', 'hp' => 4, 'max' => 9, 'hex' => '1,0', 'stats' => $plain],
        ['seat' => 2, 'id' => 'e', 'name' => 'Foe', 'hp' => 9, 'max' => 9, 'hex' => '4,-4', 'stats' => $plain],
    ], SkirmishRules::default(), 10, overload: false);
    expect($e->abilityTargets(0))->toBe(['1,0']);
    $e->act(1, ['type' => 'ability', 'piece' => 0, 'target' => '1,0']);
    expect($e->pieces[1]['hp'])->toBe(7);
    $e->pieces[1]['hp'] = 9;
    $e->pieces[0]['cd'] = 0;
    $e->active = 1;
    $e->activation = null;
    $e->lastUsed = [1 => null, 2 => null];
    expect($e->abilityTargets(0))->toBeNull();
});
