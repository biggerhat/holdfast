<?php

use App\Game\Engine\RuleViolation;
use App\Game\Hex\Hex;
use App\Game\Skirmish\SkirmishBot;
use App\Game\Skirmish\SkirmishEngine;
use App\Game\Skirmish\SkirmishRules;
use App\Models\Game;
use App\Models\User;
use App\Services\Game\SeatResolver;
use Inertia\Testing\AssertableInertia as Assert;

function skirmish(array $one = ['warden', 'marksman', 'shade'], array $two = ['graviton', 'revenant', 'aeronaut']): SkirmishEngine
{
    return SkirmishEngine::start([1 => $one, 2 => $two]);
}

it('starts with three a side on their edges, seat 1 to act', function () {
    $e = skirmish();
    expect($e->pieces)->toHaveCount(6)->and($e->active)->toBe(1)->and($e->round)->toBe(1)
        ->and(array_column($e->pieces, 'hex'))->toBe(['-3,4', '-2,4', '-1,4', '3,-4', '2,-4', '1,-4'])
        ->and($e->pieces[0]['hp'])->toBe(14);
    expect(fn () => SkirmishEngine::start([1 => ['warden', 'warden', 'shade'], 2 => ['graviton', 'revenant', 'aeronaut']]))->toThrow(RuleViolation::class);
});

it('walks up to Speed, through open ground only, and once a turn', function () {
    $e = skirmish();
    expect(array_keys($e->reachable(0)))->not->toContain('-3,1');   // Speed 2
    $e->act(1, ['type' => 'move', 'piece' => 0, 'to' => '-2,3']);
    expect($e->pieces[0]['hex'])->toBe('-2,3')
        ->and(fn () => $e->act(1, ['type' => 'move', 'piece' => 0, 'to' => '-1,3']))->toThrow(RuleViolation::class, 'already moved')
        ->and(fn () => $e->act(1, ['type' => 'move', 'piece' => 1, 'to' => '-2,3']))->toThrow(RuleViolation::class, 'Another Champion');
    $e->act(1, ['type' => 'end_turn']);
    expect($e->active)->toBe(2)->and(fn () => $e->act(1, ['type' => 'end_turn']))->toThrow(RuleViolation::class, 'not your turn');
});

it('will not use the same Champion two turns running while another stands', function () {
    $e = skirmish();
    $e->act(1, ['type' => 'move', 'piece' => 0, 'to' => '-2,3']);
    $e->act(1, ['type' => 'end_turn']);
    $e->act(2, ['type' => 'end_turn']);
    expect($e->cannotAct(0))->toContain('acted last turn')->and($e->cannotAct(1))->toBeNull();
});

it('attacks in range and sight, ends the turn, and a fall ends the game when it was the last', function () {
    $e = skirmish();
    $e->pieces[1]['hex'] = '0,1';   // the Bounty Hunter, range 3
    $e->pieces[3]['hex'] = '0,-1';  // the Graviton
    $e->pieces[3]['hp'] = 2;
    expect($e->attackTargets(1))->toBe(['0,-1']);
    $e->act(1, ['type' => 'attack', 'piece' => 1, 'target' => '0,-1']);
    expect($e->pieces[3]['hex'])->toBeNull()->and($e->active)->toBe(2);
    $e->pieces[4]['hp'] = $e->pieces[5]['hp'] = 0;
    $e->pieces[4]['hex'] = $e->pieces[5]['hex'] = null;
    $e->act(2, ['type' => 'end_turn']);
    expect($e->isFinished())->toBeTrue()->and($e->winnerSeat())->toBe(1);
});

it('blocks sight with walls and Mountains', function () {
    $e = skirmish();
    $e->pieces[1]['hex'] = '-3,0';
    $e->pieces[3]['hex'] = '-1,-2';   // the Mountain at -2,-1 stands between them
    expect($e->canSee(Hex::fromKey('-3,0'), Hex::fromKey('-1,-2')))->toBeFalse()->and($e->attackTargets(1))->toBe([]);
});

it('uses abilities, which then rest for a few turns', function () {
    $e = skirmish();
    $e->pieces[0]['hex'] = '0,1';     // the Juggernaut
    $e->pieces[3]['hex'] = '1,0';     // the Graviton beside it
    $e->pieces[4]['hex'] = '-1,1';    // the Revenant beside it too
    $e->act(1, ['type' => 'ability', 'piece' => 0]);
    expect($e->pieces[3]['hp'])->toBe(12 - 4)->and($e->pieces[4]['hp'])->toBe(10 - 4)->and($e->pieces[0]['cd'])->toBe(2);

    // the Graviton pulls the Shade toward it; it cannot pull the Juggernaut
    $e->pieces[2]['hex'] = '1,3';
    $e->act(2, ['type' => 'ability', 'piece' => 3, 'target' => '1,3']);
    expect(Hex::fromKey($e->pieces[2]['hex'])->distanceTo(Hex::fromKey('1,0')))->toBeLessThan(3)->and($e->pieces[2]['hp'])->toBe(10 - 3);
    expect(fn () => $e->act(1, ['type' => 'ability', 'piece' => 0]))->toThrow(RuleViolation::class);
});

it('heals on the core, and the overload hurts far-off Champions late', function () {
    $e = skirmish();
    $e->pieces[1]['hp'] = 5;
    $e->pieces[1]['hex'] = '0,1';
    $e->act(1, ['type' => 'move', 'piece' => 1, 'to' => '0,0']);
    $e->act(1, ['type' => 'end_turn']);
    expect($e->pieces[1]['hp'])->toBe(7);

    $e->round = 8;
    $before = $e->pieces[0]['hp'];
    $e->act(2, ['type' => 'end_turn']);   // round 9, seat 1's turn begins
    expect($e->pieces[0]['hp'])->toBe($before - 1)->and($e->pieces[1]['hp'])->toBe(7);
});

it('decides on the round limit by Champions standing, then Health', function () {
    $e = skirmish();
    $e->round = 15;
    $e->pieces[3]['hp'] = 1;
    $e->act(1, ['type' => 'end_turn']);
    $e->act(2, ['type' => 'end_turn']);
    expect($e->isFinished())->toBeTrue()->and($e->winnerSeat())->toBe(1);
});

it('saves and loads, and the bot plays a whole skirmish to an end', function () {
    $e = skirmish(['swarmkeeper', 'rootwarden', 'aeronaut'], ['warden', 'shade', 'marksman']);
    $bot = new SkirmishBot;
    for ($i = 0; $i < 4; $i++) {
        $bot->act($e);
    }
    $copy = SkirmishEngine::fromArray(json_decode(json_encode($e->toArray()), true));
    expect($copy->toArray())->toEqual($e->toArray());
    for ($i = 0; $i < 80 && ! $e->isFinished(); $i++) {
        $bot->act($e);
    }
    expect($e->isFinished())->toBeTrue();
});

it('says in each ability\'s text the damage it does', function () {
    foreach (SkirmishRules::default()->d['champions'] as $id => $c) {
        $range = (int) $c['ability']['range'];
        expect(str_contains($c['ability']['text'], $c['ability']['amount'].' damage'))->toBeTrue($id)
            ->and(str_contains($c['ability']['text'], "within {$range}") || str_contains($c['ability']['text'], "range {$range}") || ($range === 1 && str_contains($c['ability']['text'], 'beside it')))->toBeTrue($id);
    }
});

it('plays against a bot through the site', function () {
    $user = User::factory()->create();
    $this->get(route('skirmish.index'))->assertOk()->assertInertia(fn (Assert $p) => $p->component('Skirmish/Index')->has('champions', 8));
    $this->actingAs($user)->post(route('skirmish.start'), ['team' => ['warden', 'warden', 'shade']])->assertSessionHasErrors('team.1');
    $this->actingAs($user)->post(route('skirmish.start'), ['team' => ['warden', 'marksman', 'shade'], 'opponent' => 'normal'])->assertRedirect();
    $game = Game::query()->latest('id')->firstOrFail();
    expect($game->game_type)->toBe(Game::TYPE_SKIRMISH)->and($game->status)->toBe(Game::ACTIVE);

    $this->actingAs($user)->get(route('skirmish.show', $game))->assertInertia(fn (Assert $p) => $p
        ->component('Skirmish/Play')->where('skirmish.you', 1)->where('skirmish.match.active', 1)->where('skirmish.bot', true)
        ->has('skirmish.match.pieces.0.options.reach')->where('skirmish.match.pieces.3.options', null));
    $this->actingAs($user)->post(route('skirmish.actions', $game), ['type' => 'move', 'piece' => 0, 'to' => '-2,3'])->assertSessionHasNoErrors();
    $this->actingAs($user)->post(route('skirmish.actions', $game), ['type' => 'end_turn'])->assertSessionHasNoErrors();
    $game->refresh();
    // the bot has answered already: it is seat 1's turn again
    expect($game->state['active'])->toBe(1)->and($game->state['round'])->toBe(2);
    $this->actingAs($user)->post(route('skirmish.actions', $game), ['type' => 'move', 'piece' => 3, 'to' => '0,0'])->assertSessionHasErrors('action');
    $this->actingAs(User::factory()->create())->post(route('skirmish.actions', $game), ['type' => 'end_turn'])->assertForbidden();
});

it('waits for a friend, who joins by the link with a team of their own', function () {
    $this->post(route('skirmish.start'), ['team' => ['warden', 'marksman', 'shade'], 'opponent' => 'friend'])->assertRedirect();
    $game = Game::query()->latest('id')->firstOrFail();
    expect($game->status)->toBe(Game::LOBBY);
    $host = $game->seats()->firstOrFail();

    // a stranger with the link sees the join form, not the match
    $this->get(route('skirmish.show', $game))->assertInertia(fn (Assert $p) => $p->where('joinable', true)->where('skirmish.match', null)->has('champions', 8));
    $this->post(route('skirmish.join', $game), ['team' => ['warden', 'graviton', 'aeronaut'], 'name' => 'Bo'])->assertRedirect(route('skirmish.show', $game));
    $game->refresh();
    expect($game->status)->toBe(Game::ACTIVE)->and($game->seats()->count())->toBe(2)->and($game->state['pieces'][3]['id'])->toBe('warden');

    $this->withCookie(SeatResolver::cookieName($game), $host->token)->get(route('skirmish.show', $game))->assertInertia(fn (Assert $p) => $p
        ->where('skirmish.you', 1)->where('skirmish.names.2', 'Bo')->where('joinable', false));
});
