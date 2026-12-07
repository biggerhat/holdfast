<?php

use App\Game\Draft\Draft;
use App\Game\Draft\DraftBot;
use App\Game\Engine\RuleViolation;
use Random\Engine\Mt19937;
use Random\Randomizer;

it('runs champions in a random order, coaches backwards from the last champion pick, and sponsors backwards again', function () {
    $d = Draft::begin([1, 2, 3, 4], new Randomizer(new Mt19937(5)));
    $o = $d['order'];
    expect($o)->toHaveCount(4)->and(Draft::total($d))->toBe(12);
    $seen = [];
    while (! Draft::complete($d)) {
        $seen[Draft::stage($d)][] = Draft::picker($d);
        $kind = Draft::KINDS[Draft::stage($d)];
        $d = Draft::pick($d, Draft::picker($d), Draft::available($d, ['a', 'b', 'c', 'd', 'e'])[0], ['a', 'b', 'c', 'd', 'e']);
    }
    expect($seen['champion'])->toBe($o)->and($seen['coach'])->toBe(array_reverse($o))->and($seen['sponsor'])->toBe($o);
    expect($seen['coach'][0])->toBe($o[3])                                   // the last champion picker picks the first coach
        ->and($seen['sponsor'][0])->toBe($o[0]);                              // and the last coach picker picks the first sponsor
});

it('refuses a pick out of turn, a duplicate, an unknown id, and anything after the end', function () {
    $d = Draft::begin([1, 2], new Randomizer(new Mt19937(1)));
    [$first, $second] = $d['order'];
    expect(fn () => Draft::pick($d, $second, 'a', ['a', 'b']))->toThrow(RuleViolation::class, 'not your pick');
    expect(fn () => Draft::pick($d, $first, 'zzz', ['a', 'b']))->toThrow(RuleViolation::class);
    $d = Draft::pick($d, $first, 'a', ['a', 'b']);
    expect(fn () => Draft::pick($d, $second, 'a', ['a', 'b']))->toThrow(RuleViolation::class, 'already picked')
        ->and(Draft::available($d, ['a', 'b']))->toBe(['b']);
    foreach (['b', 'a', 'b', 'a', 'b'] as $i => $id) {
        $d = Draft::pick($d, Draft::picker($d), $id, ['a', 'b']);
    }
    expect(Draft::complete($d))->toBeTrue()->and(Draft::picker($d))->toBeNull()
        ->and(fn () => Draft::pick($d, 1, 'a', ['a', 'b']))->toThrow(RuleViolation::class, 'over');
});

it('has bots counter-pick the Champion that has done best against what is taken, and pair a Coach with their own Champion', function () {
    $bot = new DraftBot([
        'champion' => ['a' => 0.5, 'b' => 0.5, 'c' => 0.5],
        'matchup' => ['a|c' => 0.2, 'b|c' => 0.8],
        'champion_coach' => ['b|x' => 0.3, 'b|y' => 0.7],
        'coach' => ['x' => 0.5, 'y' => 0.5],
    ]);
    $d = Draft::begin([1, 2], new Randomizer(new Mt19937(3)));
    [$first, $second] = $d['order'];
    $d = Draft::pick($d, $first, 'c', ['a', 'b', 'c']);
    expect($bot->choose($d, $second, ['a', 'b']))->toBe('b');                       // b beats c, a loses to it
    $d = Draft::pick($d, $second, 'b', ['a', 'b', 'c']);
    expect(Draft::stage($d))->toBe('coach')->and($bot->choose($d, Draft::picker($d), ['x', 'y']))->toBe('y');
});

it('falls back to a legal pick with no rating tables', function () {
    $d = Draft::begin([1, 2], new Randomizer(new Mt19937(3)));
    expect(['a', 'b'])->toContain((new DraftBot)->choose($d, $d['order'][0], ['a', 'b']));
});
