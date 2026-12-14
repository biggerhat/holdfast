<?php

use App\Models\User;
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

it('shows the site’s own page for a missing page, with the right status', function () {
    $this->get('/no-such-page')->assertNotFound()->assertInertia(fn (Assert $p) => $p->component('Error')->where('status', 404));
    $this->get('/characters/nobody')->assertNotFound()->assertInertia(fn (Assert $p) => $p->component('Error'));
    // a missing game behind a valid route too
    $this->get('/skirmish/00000000-0000-0000-0000-000000000000')->assertNotFound()->assertInertia(fn (Assert $p) => $p->component('Error'));
});

it('lists Skirmishes, Expeditions and Sieges on the dashboard, with names, never ids', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->post(route('skirmish.start'), ['team' => ['warden', 'marksman', 'shade'], 'opponent' => 'normal']);
    $this->actingAs($user)->post(route('expedition.start'), ['champion' => 'graviton']);
    $this->actingAs($user)->get(route('dashboard'))->assertInertia(fn (Assert $p) => $p
        ->component('Dashboard')
        ->has('others', 2)
        ->where('others.0.type', 'expedition')
        ->where('others.0.champion', 'graviton')
        ->where('others.1.type', 'skirmish')
        ->where('others.1.href', fn ($h) => str_contains($h, '/skirmish/'))
        ->where('names.graviton', 'Graviton'));
});

it('has one look: the old appearance page sends you to your profile', function () {
    $this->actingAs(User::factory()->create())->get('/settings/appearance')->assertRedirect('/settings/profile');
    // the Location must be absolute: a relative one resolves against /settings/ in the browser
    expect($this->actingAs(User::factory()->create())->get('/settings/appearance')->headers->get('Location'))->toMatch('#^(https?://[^/]+)?/settings/profile$#');
});

it('sends a profile only the cards it shows', function () {
    $this->get(route('characters.show', 'warden'))->assertInertia(fn (Assert $p) => $p->where('cards', fn ($cards) => count($cards) === 2));
});
