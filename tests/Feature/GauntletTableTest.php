<?php

use App\Game\Gauntlet\Run\Rules;
use App\Game\Gauntlet\Table\TableEngine;
use App\Models\Game;
use App\Models\Seat;
use App\Models\User;
use App\Services\Game\GameService;
use App\Services\Game\SeatResolver;
use Inertia\Testing\AssertableInertia as Assert;
use Pest\TestSuite;

const TABLE_PICKS = ['commander' => 'warden', 'coach' => 'commander', 'sponsor' => 'ironclad-industries'];

/** @return array{0: Game, 1: Seat} a table the host has opened */
function openTable(array $extra = []): array
{
    test()->post(route('gauntlet.tables.store'), [...TABLE_PICKS, 'name' => 'Ada', ...$extra])->assertRedirect();
    $game = Game::query()->where('game_type', Game::TYPE_TABLE)->latest('id')->firstOrFail();

    return [$game, $game->seats()->where('number', 1)->firstOrFail()];
}

/** the next requests carry no seat cookie: someone who only has the link */
function stranger()
{
    $case = TestSuite::getInstance()->test;
    (new ReflectionProperty($case, 'defaultCookies'))->setValue($case, []);

    return test()->flushSession();
}

function as_seat(Game $game, Seat $seat)
{
    return test()->withCookie(SeatResolver::cookieName($game), $seat->token);
}

it('opens a table in the lobby with the host in seat 1 and the share link being the page', function () {
    [$game, $host] = openTable(['shop_seconds' => 90, 'difficulty' => 'hard']);
    expect($game->status)->toBe(Game::LOBBY)->and($game->max_players)->toBe(8)->and($game->seats)->toHaveCount(1)
        ->and([$host->champion, $host->coach])->toBe(['warden', 'commander']);
    as_seat($game, $host)->get(route('gauntlet.tables.show', $game))->assertInertia(fn (Assert $p) => $p
        ->component('Gauntlet/TableLobby')->where('lobby.host', true)->where('lobby.bots', 7)->where('lobby.shopSeconds', 90)->where('lobby.difficulty', 'hard')
        ->where('lobby.seats.0.name', 'Ada')->where('lobby.seats.0.commander', 'Juggernaut'));
});

it('lets anyone with the link join with a Commander of their own, up to eight', function () {
    [$game] = openTable();
    foreach (range(2, 8) as $n) {
        stranger()->post(route('gauntlet.tables.join', $game), [...TABLE_PICKS, 'commander' => 'shade', 'name' => "P{$n}"])->assertRedirect(route('gauntlet.tables.show', $game));
    }
    expect($game->seats()->count())->toBe(8);
    // the ninth is turned away
    stranger()->post(route('gauntlet.tables.join', $game), [...TABLE_PICKS, 'name' => 'Late'])->assertSessionHasErrors('table');
    expect($game->seats()->count())->toBe(8);
});

it('lets a person change what they play, and leave, until the start; the seats after them move up', function () {
    [$game, $host] = openTable();
    $this->post(route('gauntlet.tables.join', $game), [...TABLE_PICKS, 'name' => 'Bo'])->assertRedirect();
    $bo = $game->seats()->where('number', 2)->firstOrFail();
    $this->post(route('gauntlet.tables.join', $game), [...TABLE_PICKS, 'name' => 'Cy'])->assertRedirect();
    as_seat($game, $bo)->patch(route('gauntlet.tables.picks', $game), [...TABLE_PICKS, 'commander' => 'graviton'])->assertSessionHasNoErrors();
    expect($bo->fresh()->champion)->toBe('graviton');
    // the host sends Bo away: Cy is seat 2 now
    as_seat($game, $host)->post(route('gauntlet.tables.leave', $game), ['seat' => 2])->assertSessionHasNoErrors();
    expect($game->seats()->orderBy('number')->pluck('name')->all())->toBe(['Ada', 'Cy']);
    // the host cannot walk out on their own table
    as_seat($game, $host)->post(route('gauntlet.tables.leave', $game))->assertSessionHasErrors('table');
});

it('refuses picks that are not on offer', function () {
    $this->post(route('gauntlet.tables.store'), [...TABLE_PICKS, 'commander' => 'nobody'])->assertSessionHasErrors('commander');
    $this->post(route('gauntlet.tables.store'), [...TABLE_PICKS, 'shop_seconds' => 7])->assertSessionHasErrors('shop_seconds');
});

it('is started by the host alone, with the rest of the eight made-up players', function () {
    [$game, $host] = openTable(['shop_seconds' => 180]);
    $this->post(route('gauntlet.tables.join', $game), [...TABLE_PICKS, 'name' => 'Bo'])->assertRedirect();
    $bo = $game->seats()->where('number', 2)->firstOrFail();
    as_seat($game, $bo)->post(route('gauntlet.tables.start', $game))->assertForbidden();
    as_seat($game, $host)->post(route('gauntlet.tables.start', $game))->assertRedirect(route('gauntlet.tables.show', $game));
    $game->refresh();
    expect($game->status)->toBe(Game::ACTIVE)->and($game->turn_deadline)->not->toBeNull();
    $t = TableEngine::fromArray($game->state);
    expect(array_column($t->entrants, 'kind'))->toBe(['human', 'human', 'bot', 'bot', 'bot', 'bot', 'bot', 'bot']);
    // it cannot be joined or started again
    stranger()->post(route('gauntlet.tables.join', $game), [...TABLE_PICKS, 'name' => 'Late'])->assertSessionHasErrors('table');
    as_seat($game, $host)->post(route('gauntlet.tables.start', $game))->assertSessionHasErrors('table');
});

it('shows each person their own run, and a stranger only the standings', function () {
    [$game, $host] = openTable();
    $this->post(route('gauntlet.tables.join', $game), [...TABLE_PICKS, 'name' => 'Bo'])->assertRedirect();
    as_seat($game, $host)->post(route('gauntlet.tables.start', $game));
    as_seat($game, $host)->get(route('gauntlet.tables.show', $game))->assertInertia(fn (Assert $p) => $p
        ->component('Gauntlet/Run')->where('run.phase', 'shop')->where('run.lobby', true)->has('run.standings', 8)->where('run.playersLeft', 8)->where('run.opponent', null)
        ->where('table.you', 1)->where('table.ready', false)->has('table.people', 2)->where('table.waitingOn', ['Bo (Juggernaut)'])
        ->where('run.standings.0.you', fn ($you) => is_bool($you)));
    // a stranger, who has no seat, watches the standings and sees nothing of anyone's shop
    stranger()->get(route('gauntlet.tables.show', $game))->assertInertia(fn (Assert $p) => $p
        ->component('Gauntlet/TableWatch')->where('watch.round', 1)->has('watch.standings', 8)->has('watch.people', 2)
        ->missing('run')->missing('table')->missing('units'));
});

it('plays a round: ready from both, the fight watched and collected, the next round dealt', function () {
    [$game, $host] = openTable();
    $this->post(route('gauntlet.tables.join', $game), [...TABLE_PICKS, 'name' => 'Bo'])->assertRedirect();
    $bo = $game->seats()->where('number', 2)->firstOrFail();
    as_seat($game, $host)->post(route('gauntlet.tables.start', $game));
    as_seat($game, $host)->post(route('gauntlet.tables.actions', $game), ['type' => 'ready'])->assertSessionHasNoErrors();
    as_seat($game, $host)->get(route('gauntlet.tables.show', $game))->assertInertia(fn (Assert $p) => $p->where('run.phase', 'waiting')->where('table.waitingOn', ['Bo (Juggernaut)']));
    // a ready shop is locked
    as_seat($game, $host)->post(route('gauntlet.tables.actions', $game), ['type' => 'reroll'])->assertSessionHasErrors('action');
    as_seat($game, $bo)->post(route('gauntlet.tables.actions', $game), ['type' => 'ready'])->assertSessionHasNoErrors();

    $show = fn (Seat $s) => as_seat($game, $s)->get(route('gauntlet.tables.show', $game));
    $show($host)->assertInertia(fn (Assert $p) => $p->where('run.phase', 'fighting')->where('run.round', 1)->has('run.opponent'));
    // each person's fight is theirs: the replay is asked for, and is the one played for their seat
    $show($host)->assertInertia(fn (Assert $p) => $p->missing('lastFight'));
    as_seat($game, $host)->get(route('gauntlet.tables.show', $game), ['X-Inertia' => 'true', 'X-Inertia-Version' => 'x', 'X-Inertia-Partial-Component' => 'Gauntlet/Run', 'X-Inertia-Partial-Data' => 'lastFight']);
    $fights = $game->events()->where('type', 'fight')->get();
    expect($fights->pluck('data.seat')->sort()->values()->all())->toContain(1, 2);

    as_seat($game, $host)->post(route('gauntlet.tables.actions', $game), ['type' => 'collect'])->assertSessionHasNoErrors();
    $show($host)->assertInertia(fn (Assert $p) => $p->where('run.phase', 'shop')->where('run.round', 2)->where('table.ready', false));
    // Bo has not watched theirs: still round 1, still fighting
    $show($bo)->assertInertia(fn (Assert $p) => $p->where('run.phase', 'fighting')->where('run.round', 1));
    as_seat($game, $host)->post(route('gauntlet.tables.actions', $game), ['type' => 'collect'])->assertSessionHasErrors('action');
});

it('moves on by itself when the shop timer has run out, and a bot finishes the shop', function () {
    [$game, $host] = openTable(['shop_seconds' => 90]);
    $this->post(route('gauntlet.tables.join', $game), [...TABLE_PICKS, 'name' => 'Bo'])->assertRedirect();
    as_seat($game, $host)->post(route('gauntlet.tables.start', $game));
    $games = app(GameService::class);
    expect($games->advanceTable($game->fresh()))->toBeFalse();
    $this->travel(91)->seconds();
    expect($games->advanceTable($game->fresh()))->toBeTrue();
    $t = TableEngine::fromArray($game->fresh()->state);
    expect($t->round)->toBe(2)->and($t->runOf(1)->pending)->not->toBeNull();
    // the fights nobody watched are collected for them, a minute and a half on
    $this->travel(2)->minutes();
    expect($games->advanceTable($game->fresh()))->toBeTrue();
    $t = TableEngine::fromArray($game->fresh()->state);
    expect($t->runOf(1)->pending)->toBeNull()->and($t->runOf(1)->round)->toBe(2);
});

it('lists your tables on the tables page and on your dashboard', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->post(route('gauntlet.tables.store'), TABLE_PICKS)->assertRedirect();
    $game = Game::query()->where('game_type', Game::TYPE_TABLE)->firstOrFail();
    $this->actingAs($user)->get(route('gauntlet.tables.index'))->assertInertia(fn (Assert $p) => $p->component('Gauntlet/Tables')->where('mine.0.uuid', $game->uuid)->where('mine.0.status', 'lobby'));
    $this->actingAs($user)->get(route('dashboard'))->assertInertia(fn (Assert $p) => $p->where('others.0.type', Game::TYPE_TABLE)->where('others.0.href', route('gauntlet.tables.show', $game)));
});

it('keeps its games out of the solo Gauntlet record and the Holdfast lists', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->post(route('gauntlet.tables.store'), TABLE_PICKS);
    $this->actingAs($user)->get(route('dashboard'))->assertInertia(fn (Assert $p) => $p->has('matches', 0)->where('gauntlet.runs', 0));
    expect(Rules::MAX_ROUNDS)->toBeGreaterThan(0);
});

it('opens a rematch with the same settings for the first to ask, and sends the rest to it', function () {
    [$game, $host] = openTable(['shop_seconds' => 90, 'difficulty' => 'hard']);
    $this->post(route('gauntlet.tables.join', $game), [...TABLE_PICKS, 'commander' => 'shade', 'name' => 'Bo']);
    $bo = $game->seats()->where('number', 2)->firstOrFail();
    as_seat($game, $host)->post(route('gauntlet.tables.start', $game));
    // not before it is over
    as_seat($game, $host)->post(route('gauntlet.tables.rematch', $game))->assertSessionHasErrors('table');
    $games = app(GameService::class);
    $engine = $games->engine($game->fresh());
    $engine->forceAdvance();
    for ($i = 0; $i < 200 && ! $engine->isFinished(); $i++) {
        $engine->forceAdvance();
    }
    expect($engine->isFinished())->toBeTrue();
    $fresh = $game->fresh();
    $fresh->update(['state' => $engine->toArray(), 'status' => Game::FINISHED]);

    as_seat($game, $host)->get(route('gauntlet.tables.show', $game))->assertInertia(fn (Assert $p) => $p->where('table.rematch', 'new'));
    as_seat($game, $host)->post(route('gauntlet.tables.rematch', $game))->assertRedirect();
    $next = Game::query()->where('game_type', Game::TYPE_TABLE)->where('status', Game::LOBBY)->firstOrFail();
    expect($next->state['lobby'])->toBe(['shop_seconds' => 90, 'difficulty' => 'hard'])->and($next->seats)->toHaveCount(1)->and($next->seats->first()->champion)->toBe('warden');
    // Bo is sent to the same lobby, and joins it there
    as_seat($game, $bo)->get(route('gauntlet.tables.show', $game))->assertInertia(fn (Assert $p) => $p->where('table.rematch', 'join'));
    as_seat($game, $bo)->post(route('gauntlet.tables.rematch', $game))->assertRedirect(route('gauntlet.tables.show', $next));
    expect(Game::query()->where('game_type', Game::TYPE_TABLE)->where('status', Game::LOBBY)->count())->toBe(1);
});
