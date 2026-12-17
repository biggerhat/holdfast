<?php

use App\Events\GameUpdated;
use App\Models\Game;
use App\Services\Game\GameService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;

beforeEach(fn () => Event::fake([GameUpdated::class]));

/** A started duel in player 1's Play phase, with chosen hands and the players adjacent. */
function duelWithHands(array $hand1, array $hand2): array
{
    [$game, $host, $guest] = startedGame();
    $state = $game->state;
    foreach ([0 => $hand1, 1 => $hand2] as $i => $hand) {
        $cards = array_values([...$hand, ...array_fill(0, 20, 'energy-strike')]);
        // an empty hand must be [], because range(1, 0) is [1, 0]
        $deck = ['cards' => array_combine(range(1, count($cards)), $cards), 'hand' => $hand === [] ? [] : range(1, count($hand)), 'discard' => [], 'removed' => []];
        $deck['draw'] = range(count($hand) + 1, count($cards));
        $state['players'][$i]['deck'] = $deck;
        $state['players'][$i]['energy'] = 6;
    }
    $state['players'][1]['hex'] = '2,0';
    $state['phase'] = 'play';
    $state['has_moved'] = true;   // nobody is dug in
    $game->update(['state' => $state]);

    return [$game->fresh(), $host, $guest];
}

function matchProps(Game $game, $seat): array
{
    $response = asSeat($seat)->get(route('games.show', $game));
    $response->assertOk();

    return $response->viewData('page')['props']['game']['match'];
}

it('opens a window that both players can see, with the right options for each', function () {
    [$game, $host, $guest] = duelWithHands(['energy-strike', 'plan-ahead'], ['brace', 'plan-ahead']);
    asSeat($host)->post(route('games.actions', $game), ['type' => 'play_card', 'instance' => 1, 'target_player' => 2])->assertSessionHasNoErrors();

    $game->refresh();
    expect($game->pending_until)->not->toBeNull()->and($game->state['pending']['responders'])->toBe([2]);

    $attacker = matchProps($game, $host);
    $defender = matchProps($game, $guest);
    expect($attacker['pending'])->toMatchArray(['source' => 1, 'responder' => 2, 'card' => 'energy-strike'])
        ->and($defender['pending']['responder'])->toBe(2)
        ->and($attacker['pending']['seconds_left'])->toBeGreaterThan(20);

    $byInstance = fn (array $m) => collect($m['mine']['hand'])->keyBy('instance');
    expect($byInstance($defender)[1]['options']['playable'])->toBeTrue()            // Brace
        ->and($byInstance($defender)[2]['options']['playable'])->toBeFalse()         // Plan Ahead
        ->and($byInstance($attacker)[2]['options']['reason'])->toBe('Waiting for a response.');
});

it('does not reveal in the window whether the defender holds a Reaction', function () {
    [$game, $host, $guest] = duelWithHands(['energy-strike'], []);
    asSeat($host)->post(route('games.actions', $game), ['type' => 'play_card', 'instance' => 1, 'target_player' => 2]);
    $pending = matchProps($game->fresh(), $host)['pending'];
    expect(array_keys($pending))->toEqualCanonicalizing(['stage', 'source', 'responder', 'card', 'target_player', 'target_hex', 'struggle', 'can_contest', 'seconds_left']);
    // and the attacker's page carries nothing from the defender's hand
    expect(json_encode(matchProps($game->fresh(), $host)['mine']))->not->toContain('brace');
});

it('lets the defender answer with a Reaction, which everyone then sees', function () {
    [$game, $host, $guest] = duelWithHands(['energy-strike'], ['brace']);
    asSeat($host)->post(route('games.actions', $game), ['type' => 'play_card', 'instance' => 1, 'target_player' => 2]);
    asSeat($guest)->post(route('games.actions', $game), ['type' => 'react', 'instance' => 1])->assertSessionHasNoErrors();

    $game->refresh();
    expect($game->state['pending'])->toBeNull()->and($game->pending_until)->toBeNull()
        ->and($game->state['players'][1]['health'])->toBe(13)
        ->and($game->events()->where('type', 'reaction_played')->first()->data['card'])->toBe('brace');
});

it('lets the defender pass, and applies the card in full', function () {
    [$game, $host, $guest] = duelWithHands(['energy-strike'], ['brace']);
    asSeat($host)->post(route('games.actions', $game), ['type' => 'play_card', 'instance' => 1, 'target_player' => 2]);
    asSeat($guest)->post(route('games.actions', $game), ['type' => 'pass_reaction'])->assertSessionHasNoErrors();
    expect($game->fresh()->state['players'][1]['health'])->toBe(11);
});

it('takes a retreat hex for Fall Back', function () {
    [$game, $host, $guest] = duelWithHands(['energy-strike'], ['fall-back']);
    asSeat($host)->post(route('games.actions', $game), ['type' => 'play_card', 'instance' => 1, 'target_player' => 2]);
    asSeat($guest)->post(route('games.actions', $game), ['type' => 'react', 'instance' => 1])->assertSessionHasErrors('action');
    asSeat($guest)->post(route('games.actions', $game), ['type' => 'react', 'instance' => 1, 'target_hex' => '1,0'])->assertSessionHasNoErrors();
    $s = $game->fresh()->state;
    expect($s['players'][1]['hex'])->toBe('1,0')->and($s['players'][1]['health'])->toBe(14);
});

it('refuses everyone but the responder, and everything else while the window is open', function () {
    [$game, $host, $guest] = duelWithHands(['energy-strike', 'plan-ahead'], ['brace']);
    asSeat($host)->post(route('games.actions', $game), ['type' => 'play_card', 'instance' => 1, 'target_player' => 2]);
    $v = $game->fresh()->version;

    asSeat($host)->post(route('games.actions', $game), ['type' => 'pass_reaction'])->assertSessionHasErrors(['action' => 'It is not your turn to respond.']);
    asSeat($host)->post(route('games.actions', $game), ['type' => 'end_turn'])->assertSessionHasErrors(['action' => 'Waiting for a response to the last card.']);
    asSeat($host)->post(route('games.actions', $game), ['type' => 'play_card', 'instance' => 2])->assertSessionHasErrors('action');
    asSeat($guest)->post(route('games.actions', $game), ['type' => 'end_turn'])->assertSessionHasErrors('action');
    expect($game->fresh()->version)->toBe($v);
});

it('only lets someone skip a silent responder after their time is up', function () {
    [$game, $host, $guest] = duelWithHands(['energy-strike'], ['brace']);
    asSeat($host)->post(route('games.actions', $game), ['type' => 'play_card', 'instance' => 1, 'target_player' => 2]);

    asSeat($host)->post(route('games.actions', $game), ['type' => 'skip_response'])->assertSessionHasErrors(['action' => 'They still have time to respond.']);
    expect($game->fresh()->state['pending'])->not->toBeNull();

    Carbon::setTestNow(now()->addSeconds(GameService::RESPONSE_SECONDS + 1));
    asSeat($host)->post(route('games.actions', $game), ['type' => 'skip_response'])->assertSessionHasNoErrors();
    $game->refresh();
    expect($game->state['pending'])->toBeNull()->and($game->state['players'][1]['health'])->toBe(11)
        ->and($game->events()->where('type', 'reaction_timed_out')->exists())->toBeTrue();
    Carbon::setTestNow();
});

it('treats the responder pressing skip as a pass, and rejects skip when nothing waits', function () {
    [$game, $host, $guest] = duelWithHands(['energy-strike'], ['brace']);
    asSeat($host)->post(route('games.actions', $game), ['type' => 'skip_response'])->assertSessionHasErrors(['action' => 'Nothing is waiting for a response.']);
    asSeat($host)->post(route('games.actions', $game), ['type' => 'play_card', 'instance' => 1, 'target_player' => 2]);
    asSeat($guest)->post(route('games.actions', $game), ['type' => 'skip_response'])->assertSessionHasNoErrors();
    expect($game->fresh()->state['pending'])->toBeNull();
});

it('gives each responder in a multi-player window a fresh clock', function () {
    [$game, $host] = newGame(3);
    guest()->post(route('games.join.store', $game), ['name' => 'Bo']);
    guest()->post(route('games.join.store', $game), ['name' => 'Cy']);
    $game->seats()->update(['ready' => true]);
    asSeat($host)->post(route('games.start', $game))->assertSessionHasNoErrors();
    $game->refresh();

    $state = $game->state;
    $deck = ['cards' => [1 => 'shockwave'] + array_combine(range(2, 21), array_fill(0, 20, 'energy-strike')), 'hand' => [1], 'discard' => [], 'removed' => [], 'draw' => range(2, 21)];
    $state['players'][0]['deck'] = $deck;
    $state['players'][0]['energy'] = 6;
    // put the other two next to seat 1, wherever the board put it
    $start = $state['players'][0]['hex'];
    [$q, $r] = array_map('intval', explode(',', $start));
    $state['players'][1]['hex'] = ($q - 1).','.$r;
    $state['players'][2]['hex'] = $q.','.($r - 1);
    $state['phase'] = 'play';
    $game->update(['state' => $state]);

    $t0 = Carbon::parse('2026-12-05 12:00:00');
    Carbon::setTestNow($t0);
    asSeat($host)->post(route('games.actions', $game), ['type' => 'play_card', 'instance' => 1])->assertSessionHasNoErrors();
    $game->refresh();
    expect($game->state['pending']['responders'])->toBe([2, 3])
        ->and($game->pending_until->equalTo($t0->copy()->addSeconds(GameService::RESPONSE_SECONDS)))->toBeTrue();

    Carbon::setTestNow($t0->copy()->addSeconds(10));
    $second = $game->seats()->where('number', 2)->first();
    asSeat($second)->post(route('games.actions', $game), ['type' => 'pass_reaction'])->assertSessionHasNoErrors();
    $game->refresh();
    expect($game->state['pending']['responders'][$game->state['pending']['index']])->toBe(3)
        ->and($game->pending_until->equalTo($t0->copy()->addSeconds(10 + GameService::RESPONSE_SECONDS)))->toBeTrue();
    Carbon::setTestNow();
});

it('keeps the log public and free of the responder’s hand', function () {
    [$game, $host, $guest] = duelWithHands(['energy-strike'], ['brace', 'interrupt']);
    asSeat($host)->post(route('games.actions', $game), ['type' => 'play_card', 'instance' => 1, 'target_player' => 2]);
    asSeat($guest)->post(route('games.actions', $game), ['type' => 'pass_reaction']);
    $logged = json_encode($game->events()->get()->map->data);
    expect($logged)->not->toContain('interrupt')->and($logged)->not->toContain('brace');
});

it('validates the new action payloads', function () {
    [$game, $host] = duelWithHands(['energy-strike'], ['brace']);
    asSeat($host)->post(route('games.actions', $game), ['type' => 'react'])->assertSessionHasErrors('instance');
    asSeat($host)->post(route('games.actions', $game), ['type' => 'react', 'instance' => 1, 'target_hex' => 'nope'])->assertSessionHasErrors('target_hex');
});

it('runs a whole Power Struggle over the wire', function () {
    [$game, $host, $guest] = duelWithHands(['crushing-blow'], []);
    asSeat($host)->post(route('games.actions', $game), ['type' => 'play_card', 'instance' => 1, 'target_player' => 2])->assertSessionHasNoErrors();
    asSeat($guest)->post(route('games.actions', $game), ['type' => 'pass_reaction'])->assertSessionHasNoErrors();

    $view = matchProps($game->fresh(), $guest)['pending'];
    expect($view['stage'])->toBe('struggle')->and($view['responder'])->toBe(2)
        ->and($view['struggle'])->toMatchArray(['attacker' => 1, 'defender' => 2, 'attacker_bid' => 0, 'defender_bid' => 0, 'turn' => 2, 'standing' => 0])
        ->and($view['can_contest'])->toBeFalse();

    asSeat($host)->post(route('games.actions', $game), ['type' => 'bid', 'bid' => 1])->assertSessionHasErrors('action');      // not their turn
    asSeat($guest)->post(route('games.actions', $game), ['type' => 'bid', 'bid' => 0])->assertSessionHasErrors('bid');       // below the minimum
    asSeat($guest)->post(route('games.actions', $game), ['type' => 'bid', 'bid' => 2])->assertSessionHasNoErrors();
    asSeat($host)->post(route('games.actions', $game), ['type' => 'bid', 'bid' => 3])->assertSessionHasNoErrors();
    asSeat($guest)->post(route('games.actions', $game), ['type' => 'concede'])->assertSessionHasNoErrors();

    $s = $game->fresh()->state;
    expect($s['pending'])->toBeNull()->and($s['players'][1]['health'])->toBe(6)
        ->and($s['players'][0]['energy'])->toBe(6 - 3 - 3)->and($s['players'][1]['energy'])->toBe(6 - 2)
        ->and($game->events()->where('type', 'struggle_resolved')->first()->data)->toMatchArray(['winner' => 1, 'attacker_spent' => 3, 'defender_spent' => 2]);
});

it('offers a contest on a Contestable card, and runs it', function () {
    [$game, $host, $guest] = duelWithHands(['energy-strike'], ['brace']);
    asSeat($host)->post(route('games.actions', $game), ['type' => 'play_card', 'instance' => 1, 'target_player' => 2]);
    expect(matchProps($game->fresh(), $guest)['pending']['can_contest'])->toBeTrue()
        ->and(matchProps($game->fresh(), $host)['pending']['can_contest'])->toBeFalse();

    asSeat($guest)->post(route('games.actions', $game), ['type' => 'contest'])->assertSessionHasErrors('bid');
    asSeat($guest)->post(route('games.actions', $game), ['type' => 'contest', 'bid' => 1])->assertSessionHasNoErrors();
    $p = matchProps($game->fresh(), $host)['pending'];
    expect($p['stage'])->toBe('struggle')->and($p['responder'])->toBe(1)->and($p['struggle']['defender_bid'])->toBe(1);
    asSeat($host)->post(route('games.actions', $game), ['type' => 'concede'])->assertSessionHasNoErrors();
    expect($game->fresh()->state['players'][1]['health'])->toBe(12);   // 3 - 1: the defender won the contest
});

it('gives up a struggle for a player who runs out of time, and for the player who presses skip', function () {
    [$game, $host, $guest] = duelWithHands(['crushing-blow'], []);
    asSeat($host)->post(route('games.actions', $game), ['type' => 'play_card', 'instance' => 1, 'target_player' => 2]);
    asSeat($guest)->post(route('games.actions', $game), ['type' => 'pass_reaction']);

    asSeat($host)->post(route('games.actions', $game), ['type' => 'skip_response'])->assertSessionHasErrors(['action' => 'They still have time to respond.']);
    Carbon::setTestNow(now()->addSeconds(GameService::RESPONSE_SECONDS + 1));
    asSeat($host)->post(route('games.actions', $game), ['type' => 'skip_response'])->assertSessionHasNoErrors();
    Carbon::setTestNow();
    expect($game->fresh()->state['pending'])->toBeNull()->and($game->fresh()->state['players'][1]['health'])->toBe(6);

    [$game, $host, $guest] = duelWithHands(['crushing-blow'], []);
    asSeat($host)->post(route('games.actions', $game), ['type' => 'play_card', 'instance' => 1, 'target_player' => 2]);
    asSeat($guest)->post(route('games.actions', $game), ['type' => 'pass_reaction']);
    asSeat($guest)->post(route('games.actions', $game), ['type' => 'skip_response'])->assertSessionHasNoErrors();   // the bidder pressing skip concedes
    expect($game->fresh()->state['pending'])->toBeNull();
});

it('keeps a hidden trap secret from everyone but its owner, until someone steps on it', function () {
    [$game, $host, $guest] = duelWithHands(['snare'], []);
    asSeat($host)->post(route('games.actions', $game), ['type' => 'play_card', 'instance' => 1, 'target_hex' => '3,-1'])->assertSessionHasNoErrors();

    $mine = matchProps($game->fresh(), $host);
    $theirs = matchProps($game->fresh(), $guest);
    expect((array) $mine['mine']['traps'])->toBe(['3,-1' => 'snare'])
        ->and((array) $theirs['mine']['traps'])->toBe([])
        // the guest's log and the stored public events say a trap was set, but never where or what

        ->and($game->events()->pluck('type')->all())->toContain('trap_set')->not->toContain('trap_placed')
        ->and(json_encode($game->events()->get()->map->data))->not->toContain('3,-1')->not->toContain('snare');

    asSeat($host)->post(route('games.actions', $game), ['type' => 'end_turn'])->assertSessionHasNoErrors();
    asSeat($guest)->post(route('games.actions', $game), ['type' => 'move', 'path' => ['3,-1', '3,-2']])->assertSessionHasNoErrors();

    $after = matchProps($game->fresh(), $guest);
    $sawIt = $game->events()->where('type', 'trap_triggered')->first();
    expect($sawIt->data)->toMatchArray(['hex' => '3,-1', 'kind' => 'snare', 'victim' => 2])
        ->and((array) matchProps($game->fresh(), $host)['mine']['traps'])->toBe([])
        ->and($after['turn']['remaining_move'])->toBe(0)
        ->and(collect($after['players'])->firstWhere('seat', 2)['hex'])->toBe('3,-1');   // stopped on the snare, never reached 3,-2
});

it('shows a Communications Array owner the enemy traps near it, and nobody else', function () {
    [$game, $host, $guest] = duelWithHands([], []);
    $state = $game->state;
    $state['board']['traps'] = ['1,-1' => ['owner' => 2, 'kind' => 'mine']];
    $state['board']['owners']['2,0'] = 1;
    $game->update(['state' => $state]);

    expect((array) matchProps($game->fresh(), $host)['mine']['spotted'])->toBe(['1,-1' => 'mine'])
        ->and((array) matchProps($game->fresh(), $guest)['mine']['spotted'])->toBe([])
        ->and((array) matchProps($game->fresh(), $guest)['mine']['traps'])->toBe(['1,-1' => 'mine']);
});
