<?php

use App\Models\Game;
use App\Models\User;
use App\Services\Game\GameService;
use App\Services\Game\SeatResolver;

it('starts a practice match against an easy bot with one click', function () {
    $response = $this->post(route('games.practice'));
    $game = Game::query()->latest('id')->firstOrFail();
    $response->assertRedirect(route('games.show', $game));
    expect($game->practice)->toBeTrue()->and($game->status)->toBe(Game::ACTIVE)->and($game->seats()->count())->toBe(2);
    $bot = $game->seats()->where('is_bot', true)->firstOrFail();
    expect($bot->bot_level)->toBe('easy');
    $host = $game->seats()->where('is_bot', false)->firstOrFail();
    $this->withCookie(SeatResolver::cookieName($game), $host->token)->get(route('games.show', $game))->assertInertia(fn ($page) => $page->component('Games/Show')->where('game.practice', true));
});

it('shows the full match log to a seat, and sends a stranger to join', function () {
    $this->post(route('games.practice'));
    $game = Game::query()->latest('id')->firstOrFail();
    $host = $game->seats()->where('is_bot', false)->firstOrFail();
    $this->withCookie(SeatResolver::cookieName($game), $host->token)->get(route('games.log', $game))->assertInertia(fn ($page) => $page->component('Games/Log')->has('log'));
    $this->withCookie(SeatResolver::cookieName($game), 'not-a-token')->get(route('games.log', $game))->assertRedirect(route('games.join', $game));
});

it('lists a signed-in player\'s matches on the dashboard', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->post(route('games.practice'));
    $this->actingAs($user)->get(route('dashboard'))->assertInertia(fn ($page) => $page->component('Dashboard')->has('matches', 1)->where('matches.0.practice', true));
});

it('lets an outsider watch a running match, with no hand and no seat', function () {
    $this->post(route('games.practice'));
    $game = Game::query()->latest('id')->firstOrFail();
    $this->get(route('games.watch', $game))->assertInertia(fn ($page) => $page->component('Games/Show')->where('game.you', null)->where('game.match.mine', null)->has('game.match.players', 2));
    $host = $game->seats()->where('is_bot', false)->firstOrFail();
    $this->withCookie(SeatResolver::cookieName($game), $host->token)->get(route('games.watch', $game))->assertRedirect(route('games.show', $game));
});

it('sends someone away from watching a game that has not begun', function () {
    $service = app(GameService::class);
    [$game] = $service->create('Ada', 2);
    $this->get(route('games.watch', $game))->assertRedirect(route('games.join', $game));
});
