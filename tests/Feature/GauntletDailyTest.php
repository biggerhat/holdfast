<?php

use App\Game\Gauntlet\Run\Daily;
use App\Game\Gauntlet\Run\Picks;
use App\Game\Gauntlet\Run\RunBotDriver;
use App\Game\Gauntlet\Run\RunEngine;
use App\Game\Gauntlet\UnitRegistry;
use App\Models\Game;
use App\Models\GauntletResult;
use App\Models\User;
use App\Services\Game\SeatResolver;
use App\Services\Gauntlet\RunView;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

afterEach(fn () => Carbon::setTestNow());

it('draws one seed and one real team a day, and a different one the next day', function () {
    $picks = Picks::default();
    $one = Daily::picks('2026-12-14');

    expect(Daily::picks('2026-12-14'))->toBe($one)->and(Daily::seed('2026-12-14'))->toBe(Daily::seed('2026-12-14'))
        ->and(Daily::seed('2026-12-15'))->not->toBe(Daily::seed('2026-12-14'))
        ->and($picks->ids('commanders'))->toContain($one['commander'])
        ->and($picks->ids('coaches'))->toContain($one['coach'])
        ->and($picks->ids('sponsors'))->toContain($one['sponsor']);
    // over a month every Commander comes up
    $commanders = collect(range(1, 31))->map(fn (int $d) => Daily::picks(sprintf('2027-01-%02d', $d))['commander'])->unique();
    expect($commanders->count())->toBeGreaterThan(4);
});

it('starts the day\'s run with the day\'s seed, team and table, the same for everyone', function () {
    Carbon::setTestNow('2026-12-14 09:00:00');
    $this->post(route('gauntlet.daily'))->assertRedirect();
    $first = Game::query()->latest('id')->firstOrFail();
    $this->post(route('gauntlet.daily'))->assertRedirect();
    $second = Game::query()->latest('id')->firstOrFail();

    expect($second->id)->not->toBe($first->id)
        ->and($first->state['daily'])->toBe('2026-12-14')->and($first->state['seed'])->toBe(Daily::seed('2026-12-14'))
        ->and($first->state['picks'])->toBe(Daily::picks('2026-12-14'))->and($first->state['difficulty'])->toBe(Daily::DIFFICULTY)
        // the same shop, modifier and table for both
        ->and($second->state['shop'])->toBe($first->state['shop'])->and($second->state['modifier'])->toBe($first->state['modifier'])
        ->and(array_column($second->state['rivals'], 'name'))->toBe(array_column($first->state['rivals'], 'name'));
});

it('gives a signed-in player one try a day, and takes them back to it', function () {
    Carbon::setTestNow('2026-12-14 09:00:00');
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('gauntlet.daily'));
    $game = Game::query()->latest('id')->firstOrFail();
    $this->actingAs($user)->post(route('gauntlet.daily'))->assertRedirect(route('gauntlet.runs.show', $game));
    expect(Game::query()->where('game_type', Game::TYPE_GAUNTLET)->count())->toBe(1);

    $this->actingAs($user)->get(route('gauntlet.index'))->assertInertia(fn (Assert $p) => $p
        ->where('daily.date', '2026-12-14')->where('daily.picks', Daily::picks('2026-12-14'))
        ->where('daily.played.uuid', $game->uuid)->where('daily.played.finished', false));

    // the next day is a new run
    Carbon::setTestNow('2026-12-15 00:30:00');
    $this->actingAs($user)->get(route('gauntlet.index'))->assertInertia(fn (Assert $p) => $p->where('daily.date', '2026-12-15')->where('daily.played', null));
    $this->actingAs($user)->post(route('gauntlet.daily'));
    expect(Game::query()->latest('id')->firstOrFail()->state['daily'])->toBe('2026-12-15');
});

it('ranks the day\'s runs of signed-in players on the day\'s board', function () {
    Carbon::setTestNow('2026-12-14 09:00:00');
    $game = fn () => Game::create(['uuid' => (string) Str::uuid(), 'status' => Game::FINISHED, 'max_players' => 1, 'game_type' => Game::TYPE_GAUNTLET]);
    $user = User::factory()->create();
    $team = Daily::picks('2026-12-14');
    GauntletResult::create(['game_id' => $game()->id, 'user_id' => $user->id, 'name' => 'Daily player', 'rounds' => 14, 'won' => false, 'hp' => 0, 'picks' => $team, 'difficulty' => 'normal', 'daily' => '2026-12-14']);
    GauntletResult::create(['game_id' => $game()->id, 'user_id' => null, 'name' => 'A guest', 'rounds' => 30, 'won' => true, 'hp' => 9, 'picks' => $team, 'difficulty' => 'normal', 'daily' => '2026-12-14']);
    GauntletResult::create(['game_id' => $game()->id, 'user_id' => $user->id, 'name' => 'Yesterday', 'rounds' => 30, 'won' => true, 'hp' => 9, 'picks' => $team, 'difficulty' => 'normal', 'daily' => '2026-12-13']);
    GauntletResult::create(['game_id' => $game()->id, 'user_id' => $user->id, 'name' => 'Ordinary', 'rounds' => 30, 'won' => true, 'hp' => 9, 'picks' => $team, 'difficulty' => 'hard']);

    $this->get(route('gauntlet.leaderboard', ['board' => 'today']))->assertInertia(fn (Assert $p) => $p
        ->where('board', 'today')->has('rows', 1)->where('rows.0.name', 'Daily player'));
    $this->get(route('gauntlet.leaderboard'))->assertInertia(fn (Assert $p) => $p->where('board', 'all')->has('rows', 4));
    $this->get(route('gauntlet.index'))->assertInertia(fn (Assert $p) => $p->where('daily.players', 1));
});

it('records the day of a daily run with its result', function () {
    Carbon::setTestNow('2026-12-14 09:00:00');
    $this->post(route('gauntlet.daily'));
    $game = Game::query()->latest('id')->firstOrFail();
    $state = $game->state;
    $state['hp'] = 1;
    $state['board'] = [];
    $state['offer'] = null;
    $game->update(['state' => $state]);
    $seat = $game->seats()->first();
    $this->withCookie(SeatResolver::cookieName($game), $seat->token)->post(route('gauntlet.runs.actions', $game), ['type' => 'ready']);

    expect(GauntletResult::query()->where('game_id', $game->id)->sole()->daily)->toStartWith('2026-12-14');
});

it('lets the player scout each rival\'s board from the round before, never this round\'s', function () {
    $registry = UnitRegistry::default();
    $run = RunEngine::start(4242, $registry, ['commander' => 'warden', 'coach' => 'commander', 'sponsor' => 'helix-dynamics'], lobby: true);
    $view = app(RunView::class);

    expect((array) $view->for($run)['scout'])->toBe([]);
    $driver = new RunBotDriver($registry);
    $driver->act($run);
    $driver->act($run);
    expect($run->round)->toBe(3);

    $scout = (array) $view->for($run)['scout'];
    expect($scout)->not->toBeEmpty();
    foreach ($scout as $id => $seen) {
        expect($seen['round'])->toBe(2)->and($seen['units'])->not->toBeEmpty();
        // on the far side of the board
        foreach ($seen['units'] as $u) {
            expect((int) explode(',', $u['hex'])[1])->toBeLessThan(0);
        }
    }
    // it survives a save
    $again = RunEngine::fromArray($run->toArray(), $registry);
    expect(array_keys((array) $view->for($again)['scout']))->toBe(array_keys($scout));
});
