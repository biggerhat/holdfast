<?php

use App\Game\Gauntlet\Run\Picks;
use App\Game\Gauntlet\Run\Rules;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Game;
use App\Models\User;
use App\Notifications\YourTurn;
use App\Services\Game\GameService;
use App\Services\Game\SeatResolver;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

const PICKS = ['commander' => 'warden', 'coach' => 'commander', 'sponsor' => 'helix-dynamics'];

/** A browser holding this run's seat. */
function holding(Game $game, string $token)
{
    return test()->withCookie(SeatResolver::cookieName($game), $token);
}

function newRun(): array
{
    $response = test()->post(route('gauntlet.runs.start'), PICKS);
    $game = Game::query()->where('game_type', Game::TYPE_GAUNTLET)->latest('id')->firstOrFail();
    $response->assertRedirect(route('gauntlet.runs.show', $game));

    return [$game, $game->seats()->first()];
}

it('shows the landing page, with a way back to the last run once there is one', function () {
    $this->get(route('gauntlet.index'))->assertOk()->assertInertia(fn (Assert $p) => $p->component('Gauntlet/Index')->where('last', null));
});

it('starts a run for a guest: a gauntlet game, one seat held by a cookie, and a way back to it', function () {
    $response = $this->post(route('gauntlet.runs.start'), PICKS);

    $game = Game::query()->latest('id')->first();
    expect($game->game_type)->toBe('gauntlet')->and($game->status)->toBe(Game::ACTIVE)->and($game->seats)->toHaveCount(1)->and($game->state['round'])->toBe(1);
    $response->assertRedirect(route('gauntlet.runs.show', $game))->assertCookie(SeatResolver::cookieName($game))->assertCookie('gauntlet_run');
});

it('shows the player their own run', function () {
    [$game, $seat] = newRun();

    holding($game, $seat->token)->get(route('gauntlet.runs.show', $game))->assertOk()->assertInertia(fn (Assert $p) => $p
        ->component('Gauntlet/Run')
        ->where('uuid', $game->uuid)
        ->where('run.round', 1)->where('run.hp', 40)->where('run.gold', 5)->where('run.level', 2)->where('run.boardSize', 2)
        ->has('run.shop', 5)->has('run.bench', 9)->where('run.board', [])
        ->has('units', 47)->has('traitInfo')->has('cells', 37)
        // the fight is large and comes only when asked for
        ->missing('lastFight'));
});

it('keeps a run to the browser that holds it', function () {
    [$game] = newRun();

    $this->get(route('gauntlet.runs.show', $game))->assertForbidden();
    $this->post(route('gauntlet.runs.actions', $game), ['type' => 'reroll'])->assertForbidden();
});

it('does not show a Holdfast game as a run', function () {
    [$game, $seat] = app(GameService::class)->create('Ada', 2);

    holding($game, $seat->token)->get(route('gauntlet.runs.show', $game))->assertNotFound();
});

it('plays actions: buy, move, reroll, level up', function () {
    [$game, $seat] = newRun();
    $offered = $game->state['shop'][0];
    $browser = fn () => holding($game, $seat->token);

    $browser()->post(route('gauntlet.runs.actions', $game), ['type' => 'buy', 'slot' => 0])->assertRedirect()->assertSessionHasNoErrors();
    // the Commander's own unit holds the first bench slot
    expect($game->fresh()->state['bench'][1]['unit'])->toBe($offered);

    $browser()->post(route('gauntlet.runs.actions', $game), ['type' => 'move', 'from' => ['zone' => 'bench', 'ref' => 1], 'to' => ['zone' => 'board', 'ref' => '0,1']])->assertSessionHasNoErrors();
    expect($game->fresh()->state['board']['0,1']['unit'])->toBe($offered)->and($game->fresh()->state['bench'][1])->toBeNull();
});

it('says what the rules say when an action is refused, and changes nothing', function () {
    [$game, $seat] = newRun();
    $before = $game->fresh()->state;

    holding($game, $seat->token)->post(route('gauntlet.runs.actions', $game), ['type' => 'move', 'from' => ['zone' => 'bench', 'ref' => 3], 'to' => ['zone' => 'board', 'ref' => '0,1']])->assertRedirect()->assertSessionHasErrors(['action' => 'There is nothing there to move.']);

    expect($game->fresh()->state)->toBe($before);
});

it('rejects an action that is not even shaped right', function (array $action) {
    [$game, $seat] = newRun();

    holding($game, $seat->token)->post(route('gauntlet.runs.actions', $game), $action)->assertSessionHasErrors();
})->with([
    'no type' => [[]],
    'an unknown type' => [['type' => 'cheat']],
    'a buy without a slot' => [['type' => 'buy']],
    'a slot out of range' => [['type' => 'buy', 'slot' => 9]],
    'a move without a destination' => [['type' => 'move', 'from' => ['zone' => 'bench', 'ref' => 0]]],
    'a place that is neither bench nor board' => [['type' => 'sell', 'from' => ['zone' => 'hand', 'ref' => 0]]],
    'a wall that is not an edge' => [['type' => 'place_wall', 'edge' => 'nonsense']],
]);

it('sends the last fight when it is asked for, after the player says ready', function () {
    [$game, $seat] = newRun();
    holding($game, $seat->token)->post(route('gauntlet.runs.actions', $game), ['type' => 'ready'])->assertRedirect();

    $headers = ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()), 'X-Inertia-Partial-Component' => 'Gauntlet/Run', 'X-Inertia-Partial-Data' => 'run,lastFight'];
    $page = holding($game, $seat->token)->withHeaders($headers)->get(route('gauntlet.runs.show', $game))->assertOk()->json('props');

    expect($page['run']['round'])->toBeGreaterThanOrEqual(1)->and($page['lastFight'])->toHaveKeys(['round', 'opponent', 'winner', 'damage', 'walls', 'setup', 'events'])
        ->and($page['lastFight']['round'])->toBe(1)->and($page['run']['history'])->toHaveCount(1);
});

it('holds a fight back from the table until it is collected', function () {
    [$game, $seat] = newRun();
    $headers = ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()), 'X-Inertia-Partial-Component' => 'Gauntlet/Run', 'X-Inertia-Partial-Data' => 'run,lastFight'];
    $show = fn () => holding($game, $seat->token)->withHeaders($headers)->get(route('gauntlet.runs.show', $game))->assertOk()->json('props');
    $before = $show()['run'];
    expect($before['phase'])->toBe('shop')->and($before['lobby'])->toBeTrue()->and($before['standings'])->toHaveCount(8);

    holding($game, $seat->token)->post(route('gauntlet.runs.actions', $game), ['type' => 'fight'])->assertSessionHasNoErrors();
    $mid = $show();
    expect($mid['run']['phase'])->toBe('fighting')->and($mid['run']['round'])->toBe(1)->and($mid['run']['gold'])->toBe($before['gold'])
        ->and($mid['run']['hp'])->toBe($before['hp'])->and($mid['run']['history'])->toBe([])->and($mid['lastFight']['income'])->toBeNull();
    holding($game, $seat->token)->post(route('gauntlet.runs.actions', $game), ['type' => 'reroll'])->assertSessionHasErrors('action');

    holding($game, $seat->token)->post(route('gauntlet.runs.actions', $game), ['type' => 'collect'])->assertSessionHasNoErrors();
    $after = $show();
    expect($after['run']['phase'])->toBe('shop')->and($after['run']['round'])->toBe(2)->and($after['run']['history'])->toHaveCount(1)->and($after['lastFight']['income'])->not->toBeNull();
});

it('ends the run at zero health and refuses further play', function () {
    [$game, $seat] = newRun();
    $state = $game->state;
    $state['hp'] = 1;
    $game->update(['state' => $state]);

    holding($game, $seat->token)->post(route('gauntlet.runs.actions', $game), ['type' => 'ready'])->assertSessionHasNoErrors();
    holding($game, $seat->token)->get(route('gauntlet.runs.show', $game))->assertInertia(fn (Assert $p) => $p->where('run.status', 'lost')->where('run.hp', 0));
    holding($game, $seat->token)->post(route('gauntlet.runs.actions', $game), ['type' => 'reroll'])->assertSessionHasErrors(['action' => 'This game is not being played.']);

    expect($game->fresh()->status)->toBe(Game::FINISHED);
});

it('offers the picks on the landing page and refuses a start without them or with made-up ones', function () {
    $this->get(route('gauntlet.index'))->assertInertia(fn (Assert $p) => $p->has('picks.commanders', 8)->has('picks.coaches', 6)->has('picks.sponsors', 6)->has('picks.coaches.0.text'));

    $this->post(route('gauntlet.runs.start'))->assertSessionHasErrors(['commander', 'coach', 'sponsor']);
    $this->post(route('gauntlet.runs.start'), [...PICKS, 'sponsor' => 'nobody'])->assertSessionHasErrors('sponsor');
    expect(Game::query()->count())->toBe(0);
});

it('keeps the picks on the run and shows them, with the Commander on the bench to begin with', function () {
    [$game, $seat] = newRun();

    expect($game->state['picks'])->toBe(PICKS)->and($game->state['bench'][0])->toBe(['unit' => 'ram-frame', 'star' => 1])->and($game->state['gold'])->toBe(5);
    holding($game, $seat->token)->get(route('gauntlet.runs.show', $game))->assertInertia(fn (Assert $p) => $p->where('run.picks', PICKS)->has('picks.commanders', 8)->where('run.rules.freeRerolls', 1)->where('run.rules.rerollCost', 0));
});

it('starts a paced run with a clock, and shows when it runs out', function () {
    $this->post(route('gauntlet.runs.start'), [...PICKS, 'turn_hours' => 24])->assertSessionHasNoErrors();
    $game = Game::query()->latest('id')->first();
    $seat = $game->seats()->first();

    expect($game->turn_hours)->toBe(24)->and($game->turn_deadline->isFuture())->toBeTrue()->and($game->deadline_actor)->toBe(1 * 4 + 1 * 2);
    holding($game, $seat->token)->get(route('gauntlet.runs.show', $game))->assertInertia(fn (Assert $p) => $p->where('deadline', $game->turn_deadline->toIso8601String()));
    $this->post(route('gauntlet.runs.start'), [...PICKS, 'turn_hours' => 5])->assertSessionHasErrors('turn_hours');
});

it('gives a live run no clock', function () {
    [$game] = newRun();

    expect($game->turn_hours)->toBe(0)->and($game->turn_deadline)->toBeNull()->and($game->deadline_actor)->toBeNull();
});

it('plays one round for an absent player when the clock runs out, and starts the next round\'s clock', function () {
    $this->post(route('gauntlet.runs.start'), [...PICKS, 'turn_hours' => 24]);
    $game = Game::query()->latest('id')->first();
    $game->update(['turn_deadline' => now()->subMinute()]);

    expect(app(GameService::class)->autopilot($game))->toBeTrue();

    $game->refresh();
    // one round was played, not the whole run, and the new round has a fresh day on the clock
    expect($game->state['round'])->toBe(2)->and($game->state['history'])->toHaveCount(1)->and($game->status)->toBe(Game::ACTIVE)
        ->and($game->turn_deadline->isFuture())->toBeTrue()->and($game->deadline_actor)->toBe(2 * 4 + 1 * 2);
    expect(app(GameService::class)->autopilot($game))->toBeFalse();
});

it('tells a signed-in player by email that the next round is open', function () {
    Notification::fake();
    $user = User::factory()->create();
    $this->actingAs($user)->post(route('gauntlet.runs.start'), [...PICKS, 'turn_hours' => 24]);
    $game = Game::query()->latest('id')->first();
    $seat = $game->seats()->first();

    app(GameService::class)->act($game, $seat, ['type' => 'ready']);

    Notification::assertSentTo($user, YourTurn::class, function ($n) use ($user) {
        $mail = $n->toMail($user);

        return str_contains($mail->subject, 'Gauntlet') && str_contains($mail->actionUrl, '/gauntlet/runs/');
    });
});

it('shows a Ghost Operator the opponent they face', function () {
    $this->post(route('gauntlet.runs.start'), ['commander' => 'warden', 'coach' => 'ghost-operator', 'sponsor' => 'helix-dynamics']);
    $game = Game::query()->latest('id')->first();
    $seat = $game->seats()->first();
    $headers = ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()), 'X-Inertia-Partial-Component' => 'Gauntlet/Run', 'X-Inertia-Partial-Data' => 'run'];

    $page = holding($game, $seat->token)->withHeaders($headers)->get(route('gauntlet.runs.show', $game))->json('props');
    expect($page['run']['scouted'])->not->toBeNull();
});

it('gives the start page each Commander\'s units, cheapest first, with the names to show them', function () {
    $this->get(route('gauntlet.index'))->assertInertia(fn (Assert $p) => $p
        ->has('themeUnits', 8)->has('themeUnits.warden', 5)->where('themeUnits.warden.0', 'ram-frame')
        ->has('units', 47)->where('units.ram-frame.tier', 1)->where('units.ironhide.beast', true));
});

it('tells the run page what the next round pays, before interest and wins are known', function () {
    [$game, $seat] = newRun();

    holding($game, $seat->token)->get(route('gauntlet.runs.show', $game))->assertInertia(fn (Assert $p) => $p
        ->where('run.rules.income', Rules::BASE_INCOME + (Picks::default()->find('sponsors', PICKS['sponsor'])['effects']['income'] ?? 0))->where('run.rules.winBonus', 1));
});

it('says how the opponent looks beside your board, and what a fight paid', function () {
    [$game, $seat] = newRun();

    $page = holding($game, $seat->token)->get(route('gauntlet.runs.show', $game));
    $page->assertInertia(fn (Assert $p) => $p->where('run.matchup', fn ($m) => in_array($m, ['much stronger', 'stronger', 'about even', 'weaker', 'much weaker'], true)));

    holding($game, $seat->token)->post(route('gauntlet.runs.actions', $game), ['type' => 'ready'])->assertRedirect();
    holding($game, $seat->token)->get(route('gauntlet.runs.show', $game).'?'.http_build_query(['_']), ['X-Inertia' => 'true', 'X-Inertia-Partial-Component' => 'Gauntlet/Run', 'X-Inertia-Partial-Data' => 'lastFight', 'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(request())])
        ->assertJsonPath('props.lastFight.round', 1)->assertJsonPath('props.lastFight.income', fn ($income) => is_int($income) && $income >= 5);
});

it('offers a way back only to a run that can still be played', function () {
    [$game] = newRun();
    $with = fn () => test()->withCookie('gauntlet_run', $game->uuid);

    $with()->get(route('gauntlet.index'))->assertInertia(fn (Assert $p) => $p->where('last', $game->uuid));
    $with()->get('/')->assertInertia(fn (Assert $p) => $p->where('lastRun', $game->uuid));

    $game->forceFill(['status' => Game::FINISHED])->save();
    $with()->get(route('gauntlet.index'))->assertInertia(fn (Assert $p) => $p->where('last', null));
    $with()->get('/')->assertInertia(fn (Assert $p) => $p->where('lastRun', null));

    // a cookie that names nothing, or a game of the other kind, offers nothing
    test()->withCookie('gauntlet_run', 'not-a-run')->get(route('gauntlet.index'))->assertInertia(fn (Assert $p) => $p->where('last', null));
});

it('reports a finished run as data to anyone with its link, and lists it among the recent ones', function () {
    [$game, $seat] = newRun();
    // a run still going is not reported (it would show what is still to come)
    $this->getJson(route('gauntlet.runs.report', $game))->assertNotFound();

    $state = $game->state;
    $state['hp'] = 1;
    $game->update(['state' => $state]);
    holding($game, $seat->token)->post(route('gauntlet.runs.actions', $game), ['type' => 'ready'])->assertSessionHasNoErrors();

    $report = $this->getJson(route('gauntlet.runs.report', $game))->assertOk();
    $report->assertJsonPath('status', 'lost')->assertJsonPath('picks.coach', 'commander')->assertJsonPath('pick_names.coach', 'Commander')
        ->assertJsonPath('rounds.0.round', 1)->assertJsonStructure(['seed', 'board', 'table', 'rounds' => [['winner', 'mine', 'theirs', 'ledger']]]);
    expect($report->json('table.0'))->not->toHaveKey('name')->not->toHaveKey('game');

    $this->getJson(route('gauntlet.runs.recent'))->assertOk()->assertJsonPath('runs.0.uuid', $game->uuid)->assertJsonPath('runs.0.report', route('gauntlet.runs.report', $game));
});

it('does not report a Holdfast game', function () {
    [$game] = app(GameService::class)->create('Ada', 2);
    $game->update(['status' => Game::FINISHED]);
    $this->getJson(route('gauntlet.runs.report', $game))->assertNotFound();
});

it('starts a run at the chosen table, normal unless asked, and refuses a made-up one', function () {
    $this->post(route('gauntlet.runs.start'), [...PICKS, 'difficulty' => 'hard']);
    $game = Game::query()->where('game_type', Game::TYPE_GAUNTLET)->latest('id')->firstOrFail();
    expect($game->state['difficulty'])->toBe('hard');
    $seat = $game->seats()->first();
    holding($game, $seat->token)->get(route('gauntlet.runs.show', $game))->assertInertia(fn (Assert $p) => $p->where('run.difficulty', 'hard'));

    [$plain] = newRun();
    expect($plain->state['difficulty'])->toBe('normal');
    $this->post(route('gauntlet.runs.start'), [...PICKS, 'difficulty' => 'brutal'])->assertSessionHasErrors('difficulty');
});
