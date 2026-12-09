<?php

use App\Models\Game;
use App\Models\Seat;
use App\Models\User;
use App\Services\Game\RatingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function ratedGame(User $a, User $b, int $winner, array $extra = []): Game
{
    $game = Game::create(['uuid' => (string) Str::uuid(), 'status' => Game::FINISHED, 'max_players' => 2, 'winner_seat' => $winner, ...$extra]);
    foreach ([[1, $a], [2, $b]] as [$n, $u]) {
        Seat::create(['game_id' => $game->id, 'number' => $n, 'name' => $u->name, 'token' => Str::random(40), 'user_id' => $u->id, 'champion' => 'warden', 'coach' => 'machine-oracle', 'sponsor' => 'helix-dynamics']);
    }

    return $game;
}

it('moves ratings when two signed-in players finish a match, once', function () {
    [$a, $b] = [User::factory()->create(), User::factory()->create()];
    $game = ratedGame($a, $b, 1);
    app(RatingService::class)->record($game);
    app(RatingService::class)->record($game->fresh());
    expect($a->fresh()->rating)->toBe(1012)->and($b->fresh()->rating)->toBe(988)->and($a->fresh()->rated_games)->toBe(1)->and($b->fresh()->rated_wins)->toBe(0);
});

it('does not rate practice matches or a match against a guest', function () {
    [$a, $b] = [User::factory()->create(), User::factory()->create()];
    app(RatingService::class)->record(ratedGame($a, $b, 1, ['practice' => true]));
    $game = ratedGame($a, $b, 1);
    $game->seats()->where('number', 2)->update(['user_id' => null]);
    app(RatingService::class)->record($game);
    expect($a->fresh()->rating)->toBe(1000)->and($a->fresh()->rated_games)->toBe(0);
});

it('shows the stats page to anyone', function () {
    [$a, $b] = [User::factory()->create(), User::factory()->create()];
    ratedGame($a, $b, 2);
    $this->get(route('stats'))->assertOk()->assertInertia(fn ($p) => $p->component('Stats')->where('matches', 1)->has('champions', 1));
    $this->actingAs($a)->get(route('stats'))->assertInertia(fn ($p) => $p->where('mine.games', 1)->where('mine.wins', 0));
});

it('lets a signed-in player add a finished guest match to their history, once', function () {
    $a = User::factory()->create();
    $game = ratedGame($a, User::factory()->create(), 1);
    $game->seats()->where('number', 1)->update(['user_id' => null]);
    $seat = $game->seats()->where('number', 1)->first();
    $me = User::factory()->create();
    $this->actingAs($me)->withCookie('hf_seat_'.$game->uuid, $seat->token)->post(route('games.claim', $game))->assertRedirect();
    expect($seat->fresh()->user_id)->toBe($me->id);
    $this->actingAs($me)->withCookie('hf_seat_'.$game->uuid, $seat->token)->post(route('games.claim', $game))->assertSessionHasErrors('action');
});

it('shows a finished match to anyone with the link, and hides an unfinished one', function () {
    [$a, $b] = [User::factory()->create(), User::factory()->create()];
    $game = ratedGame($a, $b, 1);
    $this->get(route('games.result', $game))->assertOk()->assertInertia(fn ($p) => $p->component('Games/Log')->where('public', true)->has('seats', 2)->where('seats.0.champion_name', fn ($n) => is_string($n) && $n !== 'warden'));
    $game->update(['status' => Game::ACTIVE]);
    $this->get(route('games.result', $game))->assertNotFound();
});

it('shows a player page with rating, record and finished matches, and nothing private', function () {
    [$a, $b] = [User::factory()->create(['name' => 'Ada Player']), User::factory()->create()];
    $game = ratedGame($a, $b, 1);
    $this->get(route('players.show', $a))->assertOk()->assertInertia(fn ($p) => $p->component('Player')
        ->where('player.name', 'Ada Player')->has('record', 1)->has('matches', 1)->where('matches.0.result', 'won')->missing('player.email'));
    expect(json_encode($this->get(route('players.show', $a))->viewData('page')['props']))->not->toContain($a->email);
    $game->update(['status' => Game::ACTIVE]);
    $this->get(route('players.show', $a))->assertInertia(fn ($p) => $p->has('matches', 0));
    $this->get('/players/999999')->assertNotFound();
});
