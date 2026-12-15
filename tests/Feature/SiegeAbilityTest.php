<?php

use App\Game\Engine\RuleViolation;
use App\Game\Gauntlet\UnitRegistry;
use App\Game\Siege\SiegeEngine;
use App\Game\Siege\SiegeMap;
use App\Game\Siege\SiegeRules;
use App\Game\Siege\WaveSim;

function abilityFoe(int $id, int $hp = 600, bool $boss = false): array
{
    return ['id' => $id, 'unit' => 'x', 'name' => 'x', 'tier' => 1, 'hp' => $hp, 'armor' => 0, 'move' => 6, 'lane' => 0, 'boss' => $boss, 'bounty' => 1, 'kind' => 'walk', 'perk' => null];
}

/** A Champion that cannot shoot (so only its ability hurts) three tiles in from the north-east corner. */
function abilityChampion(): array
{
    return [['hex' => '5,-3', 'damage' => 0, 'range' => 1, 'every' => 1000, 'perk' => null, 'champion' => true]];
}

function abilitySpec(array $over = []): array
{
    return ['name' => 'Test', 'kind' => 'burst', 'radius' => 6, 'amount' => 300, 'min' => 3, 'cooldown' => 2, ...$over];
}

it('goes off once, when enough enemies are close, and hurts them all', function () {
    $foes = [abilityFoe(0), abilityFoe(1), abilityFoe(2)];
    $with = WaveSim::run(new SiegeMap(6), [], abilityChampion(), [], $foes, 2, 0, [], [], abilitySpec());
    $without = WaveSim::run(new SiegeMap(6), [], abilityChampion(), [], $foes, 2);
    expect($with['ability'])->not->toBeNull()->and($without['ability'])->toBeNull()
        ->and(count(array_filter($with['shots'], fn (array $s) => $s[0] === $with['ability'][0])))->toBe(3);
    // it only fires once however many come
    expect(count(array_unique(array_column($with['shots'], 0))))->toBe(1);
});

it('waits for the crowd: two enemies are not enough for a three-enemy trigger, a boss is', function () {
    $two = WaveSim::run(new SiegeMap(6), [], abilityChampion(), [], [abilityFoe(0), abilityFoe(1)], 40, 0, [], [], abilitySpec(['radius' => 1]));
    expect($two['ability'])->toBeNull();
    $boss = WaveSim::run(new SiegeMap(6), [], abilityChampion(), [], [abilityFoe(0, 600, true)], 40, 0, [], [], abilitySpec(['radius' => 6]));
    expect($boss['ability'])->not->toBeNull();
});

it('freezes enemies, so they take longer to arrive', function () {
    $foes = [abilityFoe(0), abilityFoe(1), abilityFoe(2)];
    $free = WaveSim::run(new SiegeMap(6), [], abilityChampion(), [], $foes, 2);
    $frozen = WaveSim::run(new SiegeMap(6), [], abilityChampion(), [], $foes, 2, 0, [], [], abilitySpec(['kind' => 'freeze', 'amount' => 0, 'ticks' => 60]));
    expect($frozen['ticks'])->toBeGreaterThan($free['ticks'] + 30);
});

it('snipes only the toughest enemy, and a frenzy makes the Champion shoot faster', function () {
    $foes = [abilityFoe(0, 500), abilityFoe(1, 900), abilityFoe(2, 500)];
    $snipe = WaveSim::run(new SiegeMap(6), [], abilityChampion(), [], $foes, 2, 0, [], [], abilitySpec(['kind' => 'snipe', 'amount' => 2000]));
    $hit = array_values(array_filter($snipe['shots'], fn (array $s) => $s[0] === $snipe['ability'][0]));
    expect($hit)->toHaveCount(1)->and($hit[0][2])->toBe(1);
    $gun = [['hex' => '5,-3', 'damage' => 40, 'range' => 6, 'every' => 10, 'perk' => null, 'champion' => true]];
    $slow = WaveSim::run(new SiegeMap(6), [], $gun, [], $foes, 2);
    $fast = WaveSim::run(new SiegeMap(6), [], $gun, [], $foes, 2, 0, [], [], abilitySpec(['kind' => 'frenzy', 'amount' => 0, 'factor' => 3, 'ticks' => 200]));
    expect(count($fast['shots']))->toBeGreaterThan(count($slow['shots']));
});

it('arms and rests: set the Champion down, arm, send the wave, and it rests two waves', function () {
    $e = new SiegeEngine(5, 'warden', UnitRegistry::default(), SiegeRules::default());
    expect(fn () => $e->act(1, ['type' => 'arm_ability']))->toThrow(RuleViolation::class, 'Champion');
    $e->act(1, ['type' => 'place', 'hex' => '2,0']);
    $e->act(1, ['type' => 'arm_ability']);
    expect($e->armed)->toBeTrue();
    $e->act(1, ['type' => 'arm_ability']);
    expect($e->armed)->toBeFalse();
    $e->act(1, ['type' => 'arm_ability']);
    // the ability is the Champion's own, from the rules, and the page can show it
    expect($e->rules()->champion('warden')['ability']['name'])->toBe('Seismic Slam');
    $e->lives = 20;
    $e->act(1, ['type' => 'start_wave']);
    $fired = $e->last['ability'] !== null;
    if ($fired) {
        expect($e->armed)->toBeFalse()->and($e->abilityCd)->toBe(2);
        expect(fn () => $e->act(1, ['type' => 'arm_ability']))->toThrow(RuleViolation::class, 'resting');
    } else {
        expect($e->armed)->toBeTrue()->and($e->abilityCd)->toBe(0);   // nobody came close enough: still armed
    }
});

it('loads a siege saved before the ability', function () {
    $d = (new SiegeEngine(5, 'warden', UnitRegistry::default(), SiegeRules::default()))->toArray();
    unset($d['armed'], $d['ability_cd']);
    $e = SiegeEngine::fromArray($d, UnitRegistry::default());
    expect($e->armed)->toBeFalse()->and($e->abilityCd)->toBe(0);
});
