<?php

use App\Models\AdminAction;
use App\Models\Game;
use App\Models\Seat;
use App\Models\User;
use App\Services\Admin\Announcement;
use App\Services\Admin\Monitor;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

function admin(array $with = []): User
{
    return User::factory()->create(['is_admin' => true, ...$with]);
}

function aGame(string $type = 'holdfast', string $status = 'active', array $with = []): Game
{
    return Game::query()->forceCreate(['uuid' => (string) Str::uuid(), 'status' => $status, 'game_type' => $type, 'max_players' => 2, 'state' => ['x' => 1], ...$with]);
}

it('is not there for anyone but an administrator: guests are sent to log in, everyone else gets a 404', function () {
    $pages = ['admin.index', 'admin.games', 'admin.users', 'admin.system', 'admin.logs', 'admin.audit'];
    foreach ($pages as $name) {
        $this->get(route($name))->assertRedirect(route('login'));
    }
    $this->actingAs(User::factory()->create());
    foreach ($pages as $name) {
        $this->get(route($name))->assertNotFound();
    }
    $this->actingAs(admin());
    foreach ($pages as $name) {
        $this->get(route($name))->assertOk();
    }
    // a suspended administrator is nobody
    $this->actingAs(admin(['suspended_at' => now()]))->get(route('admin.index'))->assertRedirect(route('login'));
});

it('writes nothing for a player who tries the actions', function () {
    $player = User::factory()->create();
    $game = aGame();
    $this->actingAs($player)->post(route('admin.games.finish', $game))->assertNotFound();
    $this->actingAs($player)->delete(route('admin.games.destroy', $game))->assertNotFound();
    $this->actingAs($player)->post(route('admin.users.admin', $player), ['admin' => true])->assertNotFound();
    expect($game->fresh()->status)->toBe('active')->and($player->fresh()->is_admin)->toBeFalse()->and(AdminAction::query()->count())->toBe(0);
});

it('shows the overview: people online, games by kind, what needs attention', function () {
    $this->actingAs($me = admin());
    aGame('siege', 'active');
    aGame('holdfast', 'lobby');
    aGame('holdfast', 'active', ['updated_at' => now()->subHours(9)])->forceFill(['updated_at' => now()->subHours(9)])->saveQuietly();
    DB::table('sessions')->insert(['id' => 's1', 'user_id' => $me->id, 'ip_address' => '1.1.1.1', 'user_agent' => 'x', 'payload' => '', 'last_activity' => now()->timestamp]);
    DB::table('sessions')->insert(['id' => 's2', 'user_id' => null, 'ip_address' => '1.1.1.2', 'user_agent' => 'x', 'payload' => '', 'last_activity' => now()->timestamp]);
    $this->get(route('admin.index'))->assertInertia(fn ($p) => $p->component('Admin/Index')
        ->where('online', ['users' => 1, 'guests' => 1])
        ->where('attention.stuck', 1)
        ->where('types.0.type', 'holdfast')->where('types.0.lobby', 1)->where('types.0.active', 1)
        ->where('types.5.type', 'siege')->where('types.5.active', 1)
        ->has('series', 14)->has('problems'));
});

it('lists games with filters, and a game with its seats', function () {
    $this->actingAs(admin());
    $a = aGame('siege', 'active');
    Seat::query()->forceCreate(['game_id' => $a->id, 'number' => 1, 'name' => 'Ada', 'token' => str_repeat('a', 48), 'champion' => 'x', 'coach' => 'y', 'sponsor' => 'z']);
    aGame('holdfast', 'finished');
    $this->get(route('admin.games'))->assertInertia(fn ($p) => $p->where('games.total', 2));
    $this->get(route('admin.games', ['type' => 'siege']))->assertInertia(fn ($p) => $p->where('games.total', 1)->where('games.items.0.uuid', $a->uuid));
    $this->get(route('admin.games', ['q' => 'Ad']))->assertInertia(fn ($p) => $p->where('games.total', 1));
    $this->get(route('admin.games', ['status' => 'bogus']))->assertSessionHasErrors('status');
    $this->get(route('admin.games.show', $a))->assertInertia(fn ($p) => $p->component('Admin/Game')->where('game.seats.0.name', 'Ada'));
});

it('ends and deletes a game, and writes both to the audit trail', function () {
    $this->actingAs($me = admin());
    $game = aGame('holdfast', 'active');
    $this->post(route('admin.games.finish', $game))->assertRedirect();
    expect($game->fresh()->status)->toBe('finished')->and($game->fresh()->winner_seat)->toBeNull();
    $this->delete(route('admin.games.destroy', $game))->assertRedirect(route('admin.games'));
    expect(Game::query()->count())->toBe(0);
    expect(AdminAction::query()->orderBy('id')->pluck('action')->all())->toBe(['game.finish', 'game.delete'])->and(AdminAction::query()->orderBy('id')->first()->admin_id)->toBe($me->id);
    $this->get(route('admin.audit'))->assertInertia(fn ($p) => $p->where('actions.total', 2)->where('actions.items.0.action', 'game.delete'));
});

it('suspends an account (signing it out everywhere), lifts it, and keeps administrators from changing their own access', function () {
    $me = admin();
    $them = User::factory()->create();
    DB::table('sessions')->insert(['id' => 's9', 'user_id' => $them->id, 'ip_address' => '1.1.1.1', 'user_agent' => 'x', 'payload' => '', 'last_activity' => now()->timestamp]);
    $this->actingAs($me)->post(route('admin.users.suspend', $them))->assertRedirect();
    expect($them->fresh()->isSuspended())->toBeTrue()->and(DB::table('sessions')->where('user_id', $them->id)->count())->toBe(0);
    // they are signed out at the next request
    auth()->logout();
    $this->actingAs($them->fresh())->get(route('dashboard'))->assertRedirect(route('login'));
    $this->assertGuest();
    $this->actingAs($me)->post(route('admin.users.restore', $them))->assertRedirect();
    expect($them->fresh()->isSuspended())->toBeFalse();
    $this->post(route('admin.users.suspend', $me))->assertStatus(422);
    $this->post(route('admin.users.admin', $me), ['admin' => false])->assertStatus(422);
    $this->post(route('admin.users.admin', $them), ['admin' => true])->assertRedirect();
    expect($them->fresh()->is_admin)->toBeTrue();
    $this->post(route('admin.users.admin', $them), ['admin' => false]);
    expect($them->fresh()->is_admin)->toBeFalse()->and(AdminAction::query()->count())->toBe(4);
});

it('searches accounts', function () {
    $this->actingAs(admin(['name' => 'Root', 'email' => 'root@example.test']));
    User::factory()->create(['name' => 'Findable Fran', 'email' => 'fran@example.test']);
    User::factory()->create(['name' => 'Other', 'email' => 'other@example.test']);
    $this->get(route('admin.users', ['q' => 'fran']))->assertInertia(fn ($p) => $p->where('users.total', 1)->where('users.items.0.name', 'Findable Fran'));
    $this->get(route('admin.users', ['show' => 'admins']))->assertInertia(fn ($p) => $p->where('users.total', 1));
});

it('posts a site banner everyone sees, and takes it down again', function () {
    $this->actingAs(admin());
    $this->post(route('admin.system.announce'), ['message' => 'Restarting at 20:00', 'level' => 'warning', 'enabled' => true])->assertRedirect();
    expect(Announcement::current())->toBe(['message' => 'Restarting at 20:00', 'level' => 'warning']);
    auth()->logout();
    $this->get('/')->assertInertia(fn ($p) => $p->where('announcement.message', 'Restarting at 20:00'));
    $this->actingAs(admin());
    $this->post(route('admin.system.announce'), ['message' => 'x', 'level' => 'info', 'enabled' => false]);
    expect(Announcement::current())->toBeNull();
    $this->post(route('admin.system.announce'), ['message' => str_repeat('a', 300), 'level' => 'info', 'enabled' => true])->assertSessionHasErrors('message');
});

it('reports the health of each part, the live game server included', function () {
    $monitor = app(Monitor::class);
    $byId = fn () => collect($monitor->health())->keyBy('id');
    expect($byId()['database']['status'])->toBe('ok')->and($byId()['cache']['status'])->toBe('ok');
    config(['live.enabled' => true]);
    expect($byId()['live']['status'])->toBe('fail');
    Cache::put('holdfast.live_stats', ['rooms' => 2, 'connections' => 5, 'tick_avg_ms' => 1, 'tick_p99_ms' => 2, 'tick_max_ms' => 3, 'budget_ms' => 100, 'kb_sent' => 1, 'at' => time()], 60);
    expect($byId()['live']['status'])->toBe('ok');
    Cache::put('holdfast.live_stats', ['rooms' => 2, 'connections' => 5, 'tick_avg_ms' => 60, 'tick_p99_ms' => 80, 'tick_max_ms' => 90, 'budget_ms' => 100, 'kb_sent' => 1, 'at' => time()], 60);
    expect($byId()['live']['status'])->toBe('warn');
    config(['live.enabled' => false]);
    expect($byId()['live']['status'])->toBe('info');
    // slow-paced games with a scheduler that never ran is a failure
    aGame('holdfast', 'active', ['turn_hours' => 24]);
    expect($byId()['scheduler']['status'])->toBe('fail');
    Cache::forever('holdfast.async_tick_at', now()->timestamp);
    expect($byId()['scheduler']['status'])->toBe('ok');
});

it('reads the newest log entries, by level', function () {
    $file = storage_path('logs/laravel-admin-test.log');
    file_put_contents($file, "[2026-12-19 10:00:00] testing.INFO: first thing\n[2026-12-19 10:01:00] testing.ERROR: it broke\nstack line one\nstack line two\n[2026-12-19 10:02:00] testing.WARNING: be careful\n");
    touch($file, time() + 100);
    try {
        $all = app(Monitor::class)->logEntries();
        expect($all[0]['message'])->toBe('be careful')->and($all[1]['level'])->toBe('error')->and($all[1]['detail'])->toContain('stack line two');
        expect(app(Monitor::class)->logEntries('error'))->toHaveCount(1);
        $this->actingAs(admin())->get(route('admin.logs', ['level' => 'error']))->assertInertia(fn ($p) => $p->where('entries.0.message', 'it broke'));
    } finally {
        unlink($file);
    }
});

it('makes an account an administrator from the command line, by email, and can revoke and list', function () {
    $user = User::factory()->create(['email' => 'Boss@Example.test']);
    $this->artisan('holdfast:admin', ['email' => 'nobody@example.test'])->expectsOutputToContain('No account has the email')->assertFailed();
    $this->artisan('holdfast:admin', ['email' => 'boss@example.test'])->expectsOutputToContain('is now an administrator')->assertSuccessful();
    expect($user->fresh()->is_admin)->toBeTrue();
    $this->artisan('holdfast:admin', ['email' => 'boss@example.test'])->expectsOutputToContain('already')->assertSuccessful();
    $this->artisan('holdfast:admin', ['--list' => true])->expectsOutputToContain('Boss@Example.test')->assertSuccessful();
    $this->artisan('holdfast:admin', ['email' => 'boss@example.test', '--revoke' => true])->expectsConfirmation('This is the only administrator. Revoke anyway?', 'yes')->assertSuccessful();
    expect($user->fresh()->is_admin)->toBeFalse();
    expect(AdminAction::query()->orderBy('id')->pluck('action')->all())->toBe(['admin.grant', 'admin.revoke'])->and(AdminAction::query()->first()->admin_id)->toBeNull();
    $this->artisan('holdfast:admin')->assertFailed();
});
