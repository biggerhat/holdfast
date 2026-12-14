<?php

use Inertia\Testing\AssertableInertia as Assert;

it('opens the front door on the world, the cast, the story and the news', function () {
    $this->get('/')->assertOk()->assertInertia(fn (Assert $p) => $p
        ->component('Welcome')
        ->has('champions', 8)
        ->where('champions.0.quote', fn ($q) => is_string($q) && $q !== '')
        ->where('lore.intro', fn ($t) => strlen($t) > 40)
        ->has('news', 3)
        ->where('news.0.date', fn ($d) => $d >= '2026-12-14'));
});

it('leads every story section on the front door with some text', function () {
    $this->get('/')->assertInertia(fn (Assert $p) => $p->where('lore.sections', fn ($sections) => collect($sections)->every(fn ($s) => is_string($s['lead']) && $s['lead'] !== '')));
});

it('lists the games', function () {
    $this->get(route('play'))->assertOk()->assertInertia(fn (Assert $p) => $p->component('Play')->has('champions', 8));
});

it('shows each Champion in every game, and 404s for anyone else', function (string $id) {
    $this->get(route('characters.show', $id))->assertOk()->assertInertia(fn (Assert $p) => $p
        ->component('Character')
        ->where('champion.id', $id)
        ->whereNot('commander', null)
        ->whereNot('skirmish', null)
        ->whereNot('siege', null)
        ->has('previous.name')
        ->has('next.name'));
})->with(['warden', 'marksman', 'shade', 'graviton', 'revenant', 'rootwarden', 'swarmkeeper', 'aeronaut']);

it('refuses a Champion who does not exist', function () {
    $this->get('/characters/nobody')->assertNotFound();
});

it('puts the cast on the story page', function () {
    $this->get(route('lore'))->assertInertia(fn (Assert $p) => $p->component('Lore')->has('champions', 8));
});
