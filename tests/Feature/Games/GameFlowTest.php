<?php

use App\Events\GameUpdated;
use App\Game\Board\Board;
use App\Game\Cards\CardRegistry;
use App\Game\Draft\Draft;
use App\Game\Engine\Phase;
use App\Game\Hex\Hex;
use App\Http\Requests\Games\GameActionRequest;
use App\Models\Game;
use App\Models\Seat;
use App\Models\User;
use App\Services\Game\GameService;
use App\Services\Game\SeatResolver;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Validator;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => Event::fake([GameUpdated::class]));

function newGame(int $max = 2): array
{
    guest()->post(route('games.store'), ['name' => 'Ada', 'max_players' => $max])->assertRedirect();
    $game = Game::latest('id')->firstOrFail();

    return [$game, $game->seats()->firstOrFail()];
}

/** Make the next requests come from a browser that holds nothing. */
function guest()
{
    $case = test()->target; // Pest hands functions a proxy; the cookie jar lives on the real test case
    (new ReflectionProperty($case, 'defaultCookies'))->setValue($case, []);

    return test();
}

/** Make the next requests come from a browser that holds this seat (and only this seat). */
function asSeat(Seat $seat)
{
    return guest()->withCookie(SeatResolver::cookieName($seat->game), $seat->token);
}

function startedGame(): array
{
    [$game, $host] = newGame();
    guest()->post(route('games.join.store', $game), ['name' => 'Bo']);
    $guest = $game->seats()->where('number', 2)->firstOrFail();
    $game->seats()->update(['ready' => true]);
    asSeat($host)->post(route('games.start', $game))->assertRedirect();

    return [$game->fresh(), $host, $guest];
}

it('lets a guest create a game and holds their seat in a cookie', function () {
    $response = $this->post(route('games.store'), ['name' => 'Ada', 'max_players' => 3]);
    $game = Game::firstOrFail();
    $seat = $game->seats()->firstOrFail();

    $response->assertRedirect(route('games.show', $game))->assertCookie(SeatResolver::cookieName($game));
    expect($game->status)->toBe('lobby')->and($game->max_players)->toBe(3)
        ->and($seat->number)->toBe(1)->and($seat->name)->toBe('Ada')->and($seat->user_id)->toBeNull()->and(strlen($seat->token))->toBe(48);
});

it('validates the create form', function (array $data, string $field) {
    $this->post(route('games.store'), $data)->assertSessionHasErrors($field);
})->with([
    'no name' => [['max_players' => 2], 'name'],
    'one player' => [['name' => 'A', 'max_players' => 1], 'max_players'],
    'seven players' => [['name' => 'A', 'max_players' => 7], 'max_players'],
]);

it('sends someone without a seat to the join page, and a seat holder to the game', function () {
    [$game, $host] = newGame();
    guest()->get(route('games.show', $game))->assertRedirect(route('games.join', $game));
    asSeat($host)->get(route('games.show', $game))->assertInertia(fn (Assert $p) => $p
        ->component('Games/Show')->where('game.you', 1)->where('game.status', 'lobby')->has('links.rejoin'));
    asSeat($host)->get(route('games.join', $game))->assertRedirect(route('games.show', $game));
});

it('fills seats in order, then turns people away', function () {
    [$game] = newGame(2);
    guest()->post(route('games.join.store', $game), ['name' => 'Bo'])->assertRedirect(route('games.show', $game));
    expect($game->seats()->pluck('name', 'number')->all())->toBe([1 => 'Ada', 2 => 'Bo']);
    guest()->post(route('games.join.store', $game), ['name' => 'Cy'])->assertSessionHasErrors('name');
    expect($game->seats()->count())->toBe(2);
});

it('lets a guest say they are ready in the lobby, and a new pick takes it back', function () {
    [$game, $host] = newGame(3);
    guest()->post(route('games.join.store', $game), ['name' => 'Bo']);
    $bo = $game->seats()->where('number', 2)->firstOrFail();
    asSeat($bo)->put(route('games.ready', $game), ['ready' => true])->assertRedirect();
    expect($bo->fresh()->ready)->toBeTrue();
    asSeat($host)->get(route('games.show', $game))->assertInertia(fn (Assert $p) => $p->where('game.seats.1.ready', true)->where('game.seats.0.ready', false));
    asSeat($bo)->put(route('games.loadout', $game), ['champion' => 'warden', 'coach' => 'commander', 'sponsor' => 'ironclad-industries'])->assertRedirect();
    expect($bo->fresh()->ready)->toBeFalse();
    guest()->put(route('games.ready', $game), ['ready' => true])->assertForbidden();
    $game->seats()->update(['ready' => true]);
    asSeat($host)->post(route('games.start', $game))->assertRedirect();
    asSeat($bo)->put(route('games.ready', $game), ['ready' => true])->assertSessionHasErrors('ready');
});

it('will not start until every human guest is ready (the host and bots count as ready)', function () {
    [$game, $host] = newGame(4);
    guest()->post(route('games.join.store', $game), ['name' => 'Bo']);
    guest()->post(route('games.join.store', $game), ['name' => 'Cy']);
    $bo = $game->seats()->where('number', 2)->firstOrFail();
    $cy = $game->seats()->where('number', 3)->firstOrFail();
    asSeat($host)->post(route('games.start', $game))->assertSessionHasErrors(['start' => 'Waiting for Bo, Cy to be ready.']);
    asSeat($bo)->put(route('games.ready', $game), ['ready' => true]);
    asSeat($host)->post(route('games.start', $game))->assertSessionHasErrors(['start' => 'Waiting for Cy to be ready.']);
    asSeat($cy)->put(route('games.ready', $game), ['ready' => true]);
    asSeat($bo)->put(route('games.ready', $game), ['ready' => false]);   // taking it back counts
    asSeat($host)->post(route('games.start', $game))->assertSessionHasErrors('start');
    expect($game->fresh()->status)->toBe('lobby');
    asSeat($bo)->put(route('games.ready', $game), ['ready' => true]);
    asSeat($host)->post(route('games.start', $game))->assertSessionHasNoErrors();
    expect($game->fresh()->status)->toBe('active');
});

it('does not wait for a bot', function () {
    [$game, $host] = newGame(3);
    asSeat($host)->post(route('games.bots.store', $game));
    asSeat($host)->post(route('games.start', $game))->assertSessionHasNoErrors();
    expect($game->fresh()->status)->toBe('active');
});

it('does not give one browser a second seat', function () {
    [$game, $host] = newGame(4);
    asSeat($host)->post(route('games.join.store', $game), ['name' => 'Again'])->assertRedirect();
    expect($game->seats()->count())->toBe(1);
});

it('restores a seat from the rejoin link on a new browser', function () {
    [$game, $host] = newGame();
    guest()->get(route('games.rejoin', [$game, $host->token]))->assertRedirect(route('games.show', $game))->assertCookie(SeatResolver::cookieName($game));
    guest()->get(route('games.rejoin', [$game, 'not-a-real-token']))->assertNotFound();
});

it('lets a signed-in user get their seat back without a cookie', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->post(route('games.store'), ['name' => 'Ada', 'max_players' => 2]);
    $game = Game::firstOrFail();
    expect($game->seats()->first()->user_id)->toBe($user->id);
    $this->actingAs($user)->get(route('games.show', $game))->assertInertia(fn (Assert $p) => $p->where('game.you', 1));
});

it('lets a seat pick its loadout in the lobby only with real components', function () {
    [$game, $host] = newGame();
    asSeat($host)->put(route('games.loadout', $game), ['champion' => 'warden', 'coach' => 'commander', 'sponsor' => 'ironclad-industries'])->assertSessionHasNoErrors();
    asSeat($host)->put(route('games.loadout', $game), ['champion' => 'nope', 'coach' => 'commander', 'sponsor' => 'ironclad-industries'])->assertSessionHasErrors('champion');
    guest()->put(route('games.loadout', $game), ['champion' => 'warden', 'coach' => 'commander', 'sponsor' => 'ironclad-industries'])->assertForbidden();
});

it('only lets the host start, and only with two players', function () {
    [$game, $host] = newGame();
    $game->seats()->update(['ready' => true]);
    asSeat($host)->post(route('games.start', $game))->assertSessionHasErrors('start');
    guest()->post(route('games.join.store', $game), ['name' => 'Bo']);
    $guest = $game->seats()->where('number', 2)->first();
    asSeat($guest)->post(route('games.start', $game))->assertForbidden();
    expect($game->fresh()->status)->toBe('lobby');

    $game->seats()->update(['ready' => true]);

    asSeat($host)->post(route('games.start', $game))->assertSessionHasNoErrors();
    $game->refresh();
    expect($game->status)->toBe('active')->and($game->state)->not->toBeNull()->and($game->version)->toBeGreaterThan(0);
    Event::assertDispatched(GameUpdated::class);
    $game->seats()->update(['ready' => true]);
    asSeat($host)->post(route('games.start', $game))->assertSessionHasErrors('start'); // cannot start twice
});

it('shows each player only their own hand, and never a token', function () {
    [$game, $host, $guest] = startedGame();
    $state = $game->state;
    $hostHand = $state['players'][0]['deck']['hand'];
    $guestHand = $state['players'][1]['deck']['hand'];
    expect($hostHand)->toHaveCount(5)->and($guestHand)->toHaveCount(5);

    $res = asSeat($host)->get(route('games.show', $game));
    $res->assertInertia(fn (Assert $p) => $p
        ->where('game.you', 1)
        ->has('game.match.mine.hand', 5)
        ->where('game.match.players.0.hand_count', 5)
        ->where('game.match.players.1.hand_count', 5)
        ->missing('game.match.players.1.hand'));

    $page = $res->viewData('page')['props'];
    $guestInstances = array_map(fn ($i) => $state['players'][1]['deck']['cards'][$i], $guestHand);
    $mineInstances = array_column($page['game']['match']['mine']['hand'], 'instance');
    expect($mineInstances)->toEqualCanonicalizing($hostHand);

    // the other seat's secret must not be anywhere in the host's page
    expect(json_encode($page))->not->toContain($guest->token)->and(json_encode($page))->not->toContain('"draw":');
});

it('never logs private events', function () {
    [$game] = startedGame();
    $types = $game->events()->pluck('type')->all();
    expect($types)->toContain('match_started', 'turn_started', 'cards_drawn')->not->toContain('cards_received');
});

it('applies a legal move, saves it, bumps the version and tells watchers', function () {
    [$game, $host] = startedGame();
    $before = $game->version;
    asSeat($host)->post(route('games.actions', $game), ['type' => 'move', 'path' => ['2,0']])->assertSessionHasNoErrors();
    $game->refresh();
    expect($game->state['players'][0]['hex'])->toBe('2,0')->and($game->version)->toBe($before + 1)
        ->and($game->events()->where('type', 'champion_moved')->exists())->toBeTrue();
    Event::assertDispatched(GameUpdated::class, fn ($e) => $e->uuid === $game->uuid && $e->version === $game->version);
});

it('rejects an illegal action with a message and changes nothing', function () {
    [$game, $host, $guest] = startedGame();
    $v = $game->version;
    asSeat($guest)->post(route('games.actions', $game), ['type' => 'move', 'path' => ['-2,0']])->assertSessionHasErrors(['action' => 'It is not your turn.']);
    asSeat($host)->post(route('games.actions', $game), ['type' => 'move', 'path' => ['0,0']])->assertSessionHasErrors('action');
    expect($game->fresh()->version)->toBe($v);
});

it('rejects malformed actions and outsiders', function () {
    [$game, $host] = startedGame();
    asSeat($host)->post(route('games.actions', $game), ['type' => 'teleport'])->assertSessionHasErrors('type');
    asSeat($host)->post(route('games.actions', $game), ['type' => 'move'])->assertSessionHasErrors('path');
    asSeat($host)->post(route('games.actions', $game), ['type' => 'move', 'path' => ['x']])->assertSessionHasErrors('path.0');
    guest()->post(route('games.actions', $game), ['type' => 'end_turn'])->assertForbidden();
});

it('refuses actions before the game starts', function () {
    [$game, $host] = newGame();
    asSeat($host)->post(route('games.actions', $game), ['type' => 'end_turn'])->assertSessionHasErrors('action');
});

it('plays a card from the hand', function () {
    [$game, $host] = startedGame();
    $props = asSeat($host)->get(route('games.show', $game))->viewData('page')['props'];
    $page = $props['game']['match'];
    $page['cards'] = $props['cards'];
    $playable = collect($page['mine']['hand'])->first(fn ($c) => $c['options']['playable'] && $page['cards'][$c['card']]['target'] === 'self');
    if ($playable === null) {
        $this->markTestSkipped('seed gave no self-target playable card');
    }
    asSeat($host)->post(route('games.actions', $game), ['type' => 'play_card', 'instance' => $playable['instance']])->assertSessionHasNoErrors();
    expect($game->fresh()->events()->where('type', 'card_played')->exists())->toBeTrue();
});

it('records the winner when the match ends', function () {
    [$game, $host] = startedGame();
    $state = $game->state;
    // hand player 1 every neutral tile but one so ending the turn wins on territory
    foreach (array_keys($state['board']['owners']) as $i => $key) {
        if ($state['board']['owners'][$key] === null && $i < 24) {
            $state['board']['owners'][$key] = 1;
        }
    }
    $game->update(['state' => $state]);
    asSeat($host)->post(route('games.actions', $game), ['type' => 'end_turn'])->assertSessionHasNoErrors();
    $game->refresh();
    expect($game->status)->toBe('finished')->and($game->winner_seat)->toBe(1);
    asSeat($host)->post(route('games.actions', $game), ['type' => 'end_turn'])->assertSessionHasErrors('action');
});

it('does not fail an action just because realtime is down', function () {
    Event::fake([]); // let the real dispatch run
    config(['broadcasting.default' => 'reverb', 'broadcasting.connections.reverb.options.host' => '127.0.0.1', 'broadcasting.connections.reverb.options.port' => 1]);
    [$game, $host] = startedGame();
    expect($game->fresh()->state['phase'])->toBe('play');
});

it('rate limits each game route on its own counter, so creating games does not lock you out of playing', function () {
    $this->withoutExceptionHandling();
    for ($i = 0; $i < 20; $i++) {
        guest()->post(route('games.store'), ['name' => 'Ada', 'max_players' => 2])->assertRedirect();
    }
    guest()->post(route('games.store'), ['name' => 'Ada', 'max_players' => 2]);
})->throws(ThrottleRequestsException::class);

it('does not let the create limit eat the join limit', function () {
    for ($i = 0; $i < 20; $i++) {
        guest()->post(route('games.store'), ['name' => 'Ada', 'max_players' => 2]);
    }
    $game = Game::latest('id')->first();
    guest()->post(route('games.join.store', $game), ['name' => 'Bo'])->assertRedirect(route('games.show', $game));
    expect($game->seats()->count())->toBe(2);
});

it('shows every viewer the same map, with terrain on every tile', function () {
    [$game, $host, $guest] = startedGame();
    $cells = fn ($seat) => asSeat($seat)->get(route('games.show', $game))->viewData('page')['props']['game']['match']['cells'];
    $mine = $cells($host);
    expect($mine)->toBe($cells($guest))->and(array_unique(array_column($mine, 'terrain')))->toContain('forest', 'reactor_core', 'energy_well', 'plain');
    // mountains can never be claimed
    foreach ($mine as $c) {
        expect($c['terrain'] !== 'mountain' || $c['claimable'] === false)->toBeTrue();
    }
});

it('starts each seat as the Champion it picked', function () {
    [$game, $host] = newGame();
    guest()->post(route('games.join.store', $game), ['name' => 'Bo']);
    $guest = $game->seats()->where('number', 2)->first();
    asSeat($host)->put(route('games.loadout', $game), ['champion' => 'marksman', 'coach' => 'saboteur', 'sponsor' => 'ironclad-industries'])->assertSessionHasNoErrors();
    asSeat($guest)->put(route('games.loadout', $game), ['champion' => 'shade', 'coach' => 'commander', 'sponsor' => 'ironclad-industries'])->assertSessionHasNoErrors();
    $game->seats()->update(['ready' => true]);
    asSeat($host)->post(route('games.start', $game))->assertSessionHasNoErrors();

    $players = $game->fresh()->state['players'];
    expect([$players[0]['stats']['health'], $players[0]['stats']['speed'], $players[0]['stats']['range']])->toBe([10, 3, 2])
        ->and([$players[1]['stats']['health'], $players[1]['stats']['speed'], $players[1]['stats']['range']])->toBe([10, 3, 1]);
    $page = asSeat($host)->get(route('games.show', $game))->viewData('page')['props']['game']['match']['players'];
    expect($page[0]['max_health'])->toBe(10)->and($page[1]['max_health'])->toBe(10);
});

it('accepts the signature slots (-1 and -2) as card instances, but nothing below them', function () {
    $rules = (new GameActionRequest)->rules();
    foreach ([[-1, true], [-2, true], [5, true], [-3, false]] as [$instance, $ok]) {
        $v = Validator::make(['type' => 'play_card', 'instance' => $instance], $rules);
        expect($v->passes())->toBe($ok, "instance {$instance}");
    }
});

describe('bots', function () {
    it('lets only the host add a bot to a lobby, into the next free seat, with a loadout and style', function () {
        [$game, $host] = newGame(3);
        guest()->post(route('games.join.store', $game), ['name' => 'Bo']);
        $guest = $game->seats()->where('number', 2)->firstOrFail();
        asSeat($guest)->post(route('games.bots.store', $game))->assertForbidden();
        asSeat($host)->post(route('games.bots.store', $game), ['style' => 'rush'])->assertRedirect();

        $bot = $game->seats()->where('number', 3)->firstOrFail();
        expect($bot->is_bot)->toBeTrue()->and($bot->bot_style)->toBe('rush')->and($bot->name)->toBe('Bot 2')
            ->and($bot->champion)->not->toBeEmpty()->and($bot->coach)->not->toBeEmpty();
        asSeat($host)->post(route('games.bots.store', $game))->assertSessionHasErrors('bots');   // full
    });

    it('lets the host edit and remove a bot, closing the gap in the seat numbers', function () {
        [$game, $host] = newGame(4);
        asSeat($host)->post(route('games.bots.store', $game));
        asSeat($host)->post(route('games.bots.store', $game));
        guest()->post(route('games.join.store', $game), ['name' => 'Cy']);   // lobby is 3 full now; the 4th seat is Cy
        $second = $game->seats()->where('number', 3)->firstOrFail();

        asSeat($host)->put(route('games.loadout', $game), ['seat' => 2, 'champion' => 'shade', 'coach' => 'ghost-operator', 'sponsor' => 'ironclad-industries', 'style' => 'hold'])->assertRedirect();
        $bot = $game->seats()->where('number', 2)->firstOrFail();
        expect([$bot->champion, $bot->coach, $bot->sponsor, $bot->bot_style])->toBe(['shade', 'ghost-operator', 'ironclad-industries', 'hold']);

        expect($bot->bot_level)->toBe('normal');   // the default
        asSeat($host)->put(route('games.loadout', $game), ['seat' => 2, 'champion' => 'shade', 'coach' => 'ghost-operator', 'sponsor' => 'ironclad-industries', 'style' => 'hold', 'level' => 'easy'])->assertRedirect();
        expect($bot->fresh()->bot_level)->toBe('easy');
        asSeat($host)->put(route('games.loadout', $game), ['seat' => 2, 'champion' => 'shade', 'coach' => 'ghost-operator', 'sponsor' => 'ironclad-industries', 'level' => 'godlike'])->assertSessionHasErrors('level');

        asSeat($host)->delete(route('games.bots.destroy', [$game, 2]))->assertRedirect();
        expect($game->seats()->orderBy('number')->pluck('number')->all())->toBe([1, 2, 3])
            ->and($second->fresh()->number)->toBe(2);
    });

    it('does not let anyone but the host edit a bot, nor treat a person as a bot', function () {
        [$game, $host] = newGame(3);
        asSeat($host)->post(route('games.bots.store', $game));
        guest()->post(route('games.join.store', $game), ['name' => 'Bo']);
        $guest = $game->seats()->where('number', 3)->firstOrFail();
        asSeat($guest)->put(route('games.loadout', $game), ['seat' => 2, 'champion' => 'shade', 'coach' => 'ghost-operator', 'sponsor' => 'ironclad-industries'])->assertForbidden();
        asSeat($guest)->delete(route('games.bots.destroy', [$game, 2]))->assertForbidden();
        asSeat($host)->delete(route('games.bots.destroy', [$game, 3]))->assertSessionHasErrors('bots');   // Bo is a person
        expect($game->seats()->count())->toBe(3);
    });

    it('starts a match with a bot, and the bot takes its turn as soon as the host ends theirs', function () {
        [$game, $host] = newGame();
        asSeat($host)->post(route('games.bots.store', $game), ['style' => 'expand']);
        $game->seats()->update(['ready' => true]);
        asSeat($host)->post(route('games.start', $game))->assertRedirect()->assertSessionHasNoErrors();
        $game->refresh();
        expect($game->status)->toBe('active')->and($game->state['active'] ?? $game->state['active_index'] ?? 0)->not->toBeNull();

        $before = $game->version;
        asSeat($host)->post(route('games.actions', $game), ['type' => 'end_turn'])->assertSessionHasNoErrors();
        $game->refresh();

        // the bot played its whole turn inside that request; if it attacked, the host answers the window and it is the host's move again
        $match = app(GameService::class)->match($game);
        for ($i = 0; $i < 6 && $match->pending !== null && $match->reactionResponder() === 1; $i++) {
            asSeat($host)->post(route('games.actions', $game), ['type' => $match->stage() === 'struggle' ? 'concede' : 'pass_reaction'])->assertSessionHasNoErrors();
            $game->refresh();
            $match = app(GameService::class)->match($game);
        }
        $before = $game->version - ($game->version - $before);
        expect($match->activePlayerId())->toBe(1)->and($match->round)->toBe(2)->and($game->version)->toBeGreaterThanOrEqual($before + 1)
            ->and($game->events()->where('type', 'turn_started')->count())->toBeGreaterThanOrEqual(3);
    });

    it('keeps playing bots until a person has to answer, and never hangs', function () {
        [$game, $host] = newGame();
        asSeat($host)->post(route('games.bots.store', $game), ['style' => 'rush']);
        $game->seats()->update(['ready' => true]);
        asSeat($host)->post(route('games.start', $game));
        $service = app(GameService::class);
        for ($i = 0; $i < 60 && $game->fresh()->status === 'active'; $i++) {
            $game->refresh();
            $match = $service->match($game);
            if ($match->pending !== null) {
                asSeat($host)->post(route('games.actions', $game), ['type' => $match->stage() === 'struggle' ? 'concede' : 'pass_reaction'])->assertSessionHasNoErrors();
            } elseif ($match->phase === Phase::Respawn) {
                $to = $match->respawnOptions(1)[0];
                $lose = array_map(fn ($h) => $h->key(), array_slice(array_values(array_filter($match->board->ownedBy(1), fn ($h) => ! $h->equals($to))), 0, $match->respawnTileCost(1)));
                asSeat($host)->post(route('games.actions', $game), ['type' => 'respawn', 'hex' => $to->key(), 'lose' => $lose])->assertSessionHasNoErrors();
            } else {
                asSeat($host)->post(route('games.actions', $game), ['type' => 'end_turn'])->assertSessionHasNoErrors();
            }
            // whatever happened, the match is waiting on the host or over, never on the bot
            $match = $service->match($game->fresh());
            if (! $match->isFinished()) {
                $waiting = $match->pending !== null ? $match->reactionResponder() : $match->activePlayerId();
                expect($waiting)->toBe(1);
            }
        }
        expect($game->fresh()->events()->count())->toBeGreaterThan(20);
    });

    it('shows bots in the lobby view, with their style', function () {
        [$game, $host] = newGame();
        asSeat($host)->post(route('games.bots.store', $game), ['style' => 'hold']);
        asSeat($host)->get(route('games.show', $game))->assertInertia(fn (Assert $page) => $page
            ->where('game.seats.1.is_bot', true)->where('game.seats.1.bot_style', 'hold')->where('game.seats.0.is_bot', false));
    });
});

it('has every bot on a big table leave its start tile and grab ground, however far the enemies are', function () {
    [$game, $host] = newGame(5);
    foreach (range(1, 4) as $_) {
        asSeat($host)->post(route('games.bots.store', $game), ['style' => 'expand']);
    }
    $game->seats()->update(['ready' => true]);
    asSeat($host)->post(route('games.start', $game))->assertSessionHasNoErrors();
    $service = app(GameService::class);
    $starts = array_map(fn ($p) => $p->startHex->key(), $service->match($game->fresh())->players);

    asSeat($host)->post(route('games.actions', $game), ['type' => 'end_turn']);
    $match = $service->match($game->fresh());
    for ($i = 0; $i < 20 && $match->pending !== null && $match->reactionResponder() === 1; $i++) {   // a bot may have attacked us on its way past
        asSeat($host)->post(route('games.actions', $game), ['type' => $match->stage() === 'struggle' ? 'concede' : 'pass_reaction']);
        $match = $service->match($game->fresh());
    }

    foreach ([2, 3, 4, 5] as $bot) {
        $p = $match->players[$bot];
        // it walked off and claimed ground (it may have stepped back onto its start tile), or it was fought on the way
        $fought = $p->deaths > 0 || $p->health < $p->stats->health;
        expect($p->hex?->key() !== $starts[$bot] || $match->board->countOwnedBy($bot) > 1 || $fought)->toBeTrue("bot {$bot} never left its start tile");
    }
});

describe('paced bots', function () {
    it('makes one bot move per nudge, waits out the pause, and hands back to the person', function () {
        config(['holdfast.bot_delay_ms' => 60000]);
        [$game, $host] = newGame();
        asSeat($host)->post(route('games.bots.store', $game));
        $game->seats()->update(['ready' => true]);
        asSeat($host)->post(route('games.start', $game));
        asSeat($host)->post(route('games.actions', $game), ['type' => 'end_turn']);
        $service = app(GameService::class);
        $game->refresh();
        expect($service->match($game)->activePlayerId())->toBe(2)->and($game->bot_ready_at)->not->toBeNull();

        $v = $game->version;
        asSeat($host)->post(route('games.bots.step', $game));          // too early: nothing happens
        expect($game->fresh()->version)->toBe($v);

        // the bot moves once per nudge; when it attacks, the host answers the window, then the bot carries on
        for ($i = 0; $i < 200 && $service->match($game->fresh())->activePlayerId() === 2; $i++) {
            $match = $service->match($game->fresh());
            if ($match->pending !== null && $match->reactionResponder() === 1) {
                asSeat($host)->post(route('games.actions', $game), ['type' => $match->stage() === 'struggle' ? 'concede' : 'pass_reaction']);

                continue;
            }
            $before = $game->fresh()->version;
            Game::whereKey($game->id)->update(['bot_ready_at' => now()->subSecond()]);
            asSeat($host)->post(route('games.bots.step', $game));
            expect($game->fresh()->version)->toBe($before + 1);        // exactly one move each time
        }
        $game->refresh();
        expect($service->match($game)->activePlayerId())->toBe(1)->and($game->bot_ready_at)->toBeNull()
            ->and($game->events()->where('type', 'turn_started')->count())->toBe(3);
    });

    it('tells the clients a bot is up', function () {
        config(['holdfast.bot_delay_ms' => 500]);
        [$game, $host] = newGame();
        asSeat($host)->post(route('games.bots.store', $game));
        $game->seats()->update(['ready' => true]);
        asSeat($host)->post(route('games.start', $game));
        asSeat($host)->get(route('games.show', $game))->assertInertia(fn (Assert $p) => $p->where('game.bot_turn', false)->where('game.bot_delay_ms', 500));
    });
});

it('lets the host pick a board shape for a two-player game, and rejects an unknown one', function () {
    guest()->post(route('games.store'), ['name' => 'Ada', 'max_players' => 2, 'map' => 'nonsense'])->assertSessionHasErrors('map');
    guest()->post(route('games.store'), ['name' => 'Ada', 'max_players' => 2, 'map' => 'ring'])->assertSessionHasNoErrors();
    $game = Game::latest('id')->firstOrFail();
    $host = $game->seats()->firstOrFail();
    expect($game->map)->toBe('ring');
    guest()->post(route('games.join.store', $game), ['name' => 'Bo']);
    $game->seats()->update(['ready' => true]);
    asSeat($host)->post(route('games.start', $game))->assertSessionHasNoErrors();
    $state = $game->fresh()->state;
    expect($game->fresh()->rules['map'])->toBe('ring')->and(count($state['board']['owners']))->toBe(54);
});

it('drafts: the host starts the draft, picks go in a snake with no duplicates, and the match starts with the picks', function () {
    guest()->post(route('games.store'), ['name' => 'Ada', 'max_players' => 3, 'mode' => 'draft'])->assertSessionHasNoErrors();
    $game = Game::latest('id')->firstOrFail();
    $host = $game->seats()->firstOrFail();
    expect($game->mode)->toBe('draft');
    guest()->post(route('games.join.store', $game), ['name' => 'Bo']);
    guest()->post(route('games.join.store', $game), ['name' => 'Cy']);
    $game->seats()->update(['ready' => true]);
    asSeat($host)->post(route('games.start', $game))->assertSessionHasNoErrors();
    $game->refresh();
    expect($game->status)->toBe('drafting');
    $seats = $game->seats()->get()->keyBy('number');

    asSeat($host)->get(route('games.show', $game))->assertInertia(fn (Assert $p) => $p->where('game.draft.stage', 'champion')->where('game.draft.total', 9)->has('game.draft.order', 3));
    $wrong = collect($game->draft['order'])->first(fn ($n) => $n !== $game->draft['order'][0]);
    asSeat($seats[$wrong])->post(route('games.draft', $game), ['pick' => 'warden'])->assertSessionHasErrors('draft');

    $picked = [];
    for ($i = 0; $i < 9; $i++) {
        $game->refresh();
        $draft = $game->draft;
        $picker = $seats[Draft::picker($draft)];
        $options = Draft::available($draft, app(CardRegistry::class)->componentIds(Draft::KINDS[Draft::stage($draft)]));
        $picked[Draft::stage($draft)][] = $options[0];
        asSeat($picker)->post(route('games.draft', $game), ['pick' => $options[0]])->assertSessionHasNoErrors();
    }
    $game->refresh();
    expect($game->status)->toBe('active');
    foreach (['champion', 'coach', 'sponsor'] as $kind) {
        expect(collect($picked[$kind])->unique()->count())->toBe(3);
    }
    expect($game->seats()->pluck('champion')->unique()->count())->toBe(3);
});

it('lets bots draft on their own and never stalls', function () {
    guest()->post(route('games.store'), ['name' => 'Ada', 'max_players' => 4, 'mode' => 'draft'])->assertSessionHasNoErrors();
    $game = Game::latest('id')->firstOrFail();
    $host = $game->seats()->firstOrFail();
    foreach (range(1, 3) as $i) {
        asSeat($host)->post(route('games.bots.store', $game));
    }
    $game->seats()->update(['ready' => true]);
    asSeat($host)->post(route('games.start', $game))->assertSessionHasNoErrors();
    $game->refresh();
    // only the host is a person: the bots picked until it was the host's turn, or the draft is over
    for ($i = 0; $i < 12 && $game->refresh()->status === 'drafting'; $i++) {
        expect(Draft::picker($game->draft))->toBe(1);
        $options = Draft::available($game->draft, app(CardRegistry::class)->componentIds(Draft::KINDS[Draft::stage($game->draft)]));
        asSeat($host)->post(route('games.draft', $game), ['pick' => $options[0]])->assertSessionHasNoErrors();
    }
    expect($game->refresh()->status)->toBe('active')->and($game->seats()->pluck('sponsor')->unique()->count())->toBe(4);
});

it('tells a seat which tiles it holds all game, so it can pick one to build a barricade on, and builds it over HTTP', function () {
    [$game, $host] = startedGame();
    $view = fn () => asSeat($host)->get(route('games.show', $game))->viewData('page')['props']['game']['match'];
    $mine = $view()['mine']['owned'];
    expect($mine)->not->toBeEmpty();
    $from = Hex::fromKey($mine[0]);
    $toward = collect($view()['cells'])->pluck('key')->first(fn ($k) => $from->distanceTo(Hex::fromKey($k)) === 1);
    asSeat($host)->post(route('games.actions', $game), ['type' => 'build', 'kind' => 'barricade', 'hex' => $mine[0], 'toward' => $toward])->assertSessionHasNoErrors();
    expect($view()['walls'])->toContain(Board::edgeKey($from, Hex::fromKey($toward)));
});

it('plays a signed-in player under their account name and asks only a guest for one', function () {
    $user = User::factory()->create(['name' => 'Account Ada']);
    $this->actingAs($user)->post(route('games.store'), ['name' => 'Typed Name', 'max_players' => 2])->assertSessionHasNoErrors();
    $game = Game::query()->latest('id')->firstOrFail();
    expect($game->seats()->where('number', 1)->value('name'))->toBe('Account Ada');
    // no name needed when signed in; a guest still has to give one
    $this->actingAs($user)->post(route('games.store'), ['max_players' => 2])->assertSessionHasNoErrors();
    auth()->logout();
    $this->post(route('games.store'), ['max_players' => 2])->assertSessionHasErrors('name');

    $bo = User::factory()->create(['name' => 'Account Bo']);
    $this->actingAs($bo)->post(route('games.join.store', $game), [])->assertSessionHasNoErrors();
    expect($game->seats()->where('number', 2)->value('name'))->toBe('Account Bo');
});
