<?php

use Inertia\Testing\AssertableInertia as Assert;

it('replays a default fight with its setup and events', function () {
    $this->get(route('gauntlet.replay'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Gauntlet/Replay')
            ->where('error', null)
            ->has('units', 38)
            ->has('cells', 37)
            ->has('setup', 8)
            ->where('events.0.t', 0)
            ->has('summary.winner')
            ->where('events.'.(count($page->toArray()['props']['events']) - 1).'.type', 'end'));
});

it('runs the boards and walls it is given', function () {
    $this->get(route('gauntlet.replay', ['a' => 'ram-frame*2,husk', 'b' => 'scout-rifle', 'walls' => '0,1|0,0']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('error', null)
            ->has('setup', 3)
            ->where('setup.0.star', 2)
            ->where('walls', ['0,0|0,1'])
            ->where('a', 'ram-frame*2,husk'));
});

it('says what is wrong instead of failing', function (array $query, string $message) {
    $this->get(route('gauntlet.replay', $query))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('events', [])
            ->where('summary', null)
            ->where('error', fn ($error) => str_contains($error, $message)));
})->with([
    'an unknown unit' => [['a' => 'ghost-unit'], 'ghost-unit'],
    'too many stars' => [['a' => 'husk*9'], '1 to 3 stars'],
    'no room' => [['a' => implode(',', array_fill(0, 16, 'husk'))], 'no room'],
    'a wall between tiles that are not neighbours' => [['walls' => '0,1|0,-1'], 'neighbouring'],
    'a wall off the board' => [['walls' => '0,1|3,3'], 'not on the board'],
    'a wall written wrong' => [['walls' => 'nonsense'], 'two tiles'],
]);

it('refuses a board spec that is absurdly long', function () {
    $this->get(route('gauntlet.replay', ['a' => str_repeat('husk,', 100)]))->assertSessionHasErrors('a');
});

it('logs energy and remaining ward so a replay can show them', function () {
    $page = $this->get(route('gauntlet.replay', ['a' => 'ram-frame,bulwark-turret', 'b' => 'husk,husk']))->viewData('page')['props'];
    $types = array_unique(array_column($page['events'], 'type'));
    $attack = collect($page['events'])->firstWhere('type', 'attack');
    $damage = collect($page['events'])->firstWhere('type', 'damage');

    expect($types)->toContain('move', 'attack', 'damage', 'death', 'end')
        ->and($attack)->toHaveKey('energy')
        ->and($damage)->toHaveKey('ward')
        ->and($page['setup'][0])->toHaveKeys(['id', 'side', 'unit', 'star', 'hex', 'max_hp', 'max_energy', 'energy']);
});
