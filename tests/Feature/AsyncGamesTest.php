<?php

use App\Models\User;
use App\Notifications\YourTurn;
use App\Services\Game\GameService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

function slowGame(): array
{
    $svc = app(GameService::class);
    $host = User::factory()->create();
    $guest = User::factory()->create();
    [$game] = $svc->create('Ada', 2, $host, turnHours: 24);
    $svc->join($game, 'Bo', $guest);
    $svc->start($game);

    return [$game->fresh(), $svc, $host, $guest];
}

it('starts a clock when a slow game begins, and tells the player who is up', function () {
    Notification::fake();
    $svc = app(GameService::class);
    $host = User::factory()->create();
    $guest = User::factory()->create();
    [$game] = $svc->create('Ada', 2, $host, turnHours: 24);
    $svc->join($game, 'Bo', $guest);
    $svc->start($game);
    $game = $game->fresh();
    expect($game->turn_deadline)->not->toBeNull()->and($game->turn_deadline->isFuture())->toBeTrue();
    Notification::assertSentTimes(YourTurn::class, 1);
});

it('leaves live games without a clock', function () {
    $svc = app(GameService::class);
    [$game] = $svc->create('Ada', 2, User::factory()->create());
    $svc->join($game, 'Bo', User::factory()->create());
    $svc->start($game);
    expect($game->fresh()->turn_deadline)->toBeNull()->and($game->fresh()->turn_hours)->toBe(0);
});

it('plays on for someone who ran out of time, and not before', function () {
    Notification::fake();
    [$game, $svc] = slowGame();
    $actor = intdiv($game->deadline_actor, 2);
    expect($svc->autopilot($game))->toBeFalse();
    $game->update(['turn_deadline' => now()->subMinute()]);
    expect($svc->autopilot($game->fresh()))->toBeTrue();
    $after = $game->fresh();
    expect(intdiv($after->deadline_actor, 2))->not->toBe($actor)->and($after->events()->where('type', 'turn_timeout')->count())->toBe(1);
});

it('lists the game as waiting on you on the dashboard', function () {
    Notification::fake();
    [$game, , $host, $guest] = slowGame();
    $up = intdiv($game->deadline_actor, 2) === 1 ? $host : $guest;
    $this->actingAs($up)->get('/dashboard')->assertInertia(fn ($p) => $p->where('matches.0.your_move', true)->where('matches.0.slow', true));
})->skip(fn () => ! config('app.key'), 'needs verified users');
