<?php

use App\Game\Live\LiveToken;
use App\Models\User;

it('shows the live page without linking to it from the front door', function () {
    $this->get('/live')->assertOk()->assertInertia(fn ($page) => $page->component('Live/Play')->has('socket.port'));
    expect($this->get('/')->getContent())->not->toContain('/live');
});

it('signs a token for the game server, one session id for the same visitor', function () {
    $first = $this->postJson('/live/join', ['name' => 'Ada', 'room' => 'main'])->assertOk()->json();
    $second = $this->postJson('/live/join', ['name' => 'Ada', 'room' => 'main'])->assertOk()->json();
    $claim = LiveToken::verify((string) config('app.key'), $first['token']);
    expect($claim['name'])->toBe('Ada')->and($claim['room'])->toBe('main')
        ->and(LiveToken::verify((string) config('app.key'), $second['token'])['sid'])->toBe($claim['sid']);
});

it('refuses a room name that is not a plain code, and can be switched off', function () {
    $this->postJson('/live/join', ['room' => '../etc'])->assertStatus(422);
    config(['live.enabled' => false]);
    $this->get('/live')->assertNotFound();
    $this->postJson('/live/join', [])->assertNotFound();
});

it('signs a signed-in player in under their account name, whatever they type', function () {
    config(['live.enabled' => true]);
    $user = User::factory()->create(['name' => 'Account Ada']);
    $this->actingAs($user)->postJson('/live/join', ['name' => 'Typed', 'room' => 'main'])->assertOk()->assertJsonPath('name', 'Account Ada');
});
