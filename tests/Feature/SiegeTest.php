<?php

use App\Game\Engine\RuleViolation;
use App\Game\Gauntlet\UnitRegistry;
use App\Game\Hex\Hex;
use App\Game\Siege\SiegeBot;
use App\Game\Siege\SiegeEngine;
use App\Game\Siege\SiegeRules;
use App\Models\Game;
use App\Models\User;
use App\Services\Game\GameService;
use Inertia\Testing\AssertableInertia as Assert;

function siege(int $seed = 7, string $champion = 'marksman'): SiegeEngine
{
    return new SiegeEngine($seed, $champion, app(UnitRegistry::class), SiegeRules::default());
}

it('builds, upgrades and sells, paying and refunding gold', function () {
    $e = siege();
    $gold = $e->gold;
    $e->act(1, ['type' => 'build', 'kind' => 'tower', 'hex' => '2,-1']);
    expect($e->gold)->toBe($gold - 8)->and($e->structures['2,-1'])->toBe(['kind' => 'tower', 'level' => 1, 'spent' => 8, 'owner' => 1]);
    $e->act(1, ['type' => 'upgrade', 'hex' => '2,-1']);
    expect($e->structures['2,-1']['level'])->toBe(2)->and($e->gold)->toBe($gold - 18);
    $e->act(1, ['type' => 'sell', 'hex' => '2,-1']);
    expect($e->structures)->toBe([])->and($e->gold)->toBe($gold - 18 + 9);
});

it('refuses the core, the corners, a taken tile, an empty purse and an unknown structure', function () {
    $e = siege();
    expect(fn () => $e->act(1, ['type' => 'build', 'kind' => 'tower', 'hex' => '0,0']))->toThrow(RuleViolation::class)
        ->and(fn () => $e->act(1, ['type' => 'build', 'kind' => 'tower', 'hex' => '6,0']))->toThrow(RuleViolation::class)
        ->and(fn () => $e->act(1, ['type' => 'build', 'kind' => 'castle', 'hex' => '2,-1']))->toThrow(RuleViolation::class);
    $e->act(1, ['type' => 'place', 'hex' => '2,-1']);
    expect(fn () => $e->act(1, ['type' => 'build', 'kind' => 'tower', 'hex' => '2,-1']))->toThrow(RuleViolation::class);
    $e->gold = 3;
    expect(fn () => $e->act(1, ['type' => 'build', 'kind' => 'tower', 'hex' => '3,-1']))->toThrow(RuleViolation::class, 'costs 8');
});

it('can be told never to let the way to the core be closed (solid walls), by a barricade, a structure or the Champion', function () {
    $e = new SiegeEngine(7, 'marksman', app(UnitRegistry::class), SiegeRules::default()->with(['pathing' => ['solid_walls' => true]]));
    $e->gold = 100;
    foreach (['1,0', '0,1', '-1,1', '-1,0'] as $hex) {
        $e->act(1, ['type' => 'build_wall', 'hex' => '0,0', 'to' => $hex]);
    }
    $e->act(1, ['type' => 'build_wall', 'hex' => '0,0', 'to' => '0,-1']);
    $gold = $e->gold;
    expect(fn () => $e->act(1, ['type' => 'build_wall', 'hex' => '0,0', 'to' => '1,-1']))->toThrow(RuleViolation::class, 'close the last way')
        ->and($e->gold)->toBe($gold)->and($e->barricades)->toHaveCount(5)
        ->and(fn () => $e->act(1, ['type' => 'place', 'hex' => '1,-1']))->toThrow(RuleViolation::class, 'close the last way')->and($e->championHex)->toBeNull();
    // a Mine never blocks
    $e->act(1, ['type' => 'build', 'kind' => 'mine', 'hex' => '2,-1']);
    expect($e->pathsOpen())->toBeTrue();
});

it('keeps barricades on the edges between tiles, few at a time, and sells them for half', function () {
    $e = siege();
    $e->gold = 200;
    $price = (int) $e->rules()->level('barricade', 1)['cost'];
    expect(fn () => $e->act(1, ['type' => 'build', 'kind' => 'barricade', 'hex' => '2,0']))->toThrow(RuleViolation::class, 'edge')
        ->and(fn () => $e->act(1, ['type' => 'build_wall', 'hex' => '2,0', 'to' => '4,0']))->toThrow(RuleViolation::class, 'neighbouring');
    $e->act(1, ['type' => 'build_wall', 'hex' => '2,0', 'to' => '3,0']);
    expect($e->gold)->toBe(200 - $price)->and(fn () => $e->act(1, ['type' => 'build_wall', 'hex' => '3,0', 'to' => '2,0']))->toThrow(RuleViolation::class, 'already')
        ->and($e->structures)->toBe([]);   // it takes no tile
    $e->act(1, ['type' => 'build', 'kind' => 'tower', 'hex' => '2,0']);   // the tile beside it is still free
    $e->act(1, ['type' => 'sell_wall', 'hex' => '3,0', 'to' => '2,0']);
    expect($e->barricades)->toBe([])->and($e->gold)->toBe(200 - $price - 8 + intdiv($price, 2));
    $max = $e->maxBarricades();
    $e->gold = 500;
    $built = 0;
    foreach ($e->map()->board->grid->cells() as $hex) {
        foreach ($hex->neighbors() as $n) {
            if ($built < $max && $e->map()->board->grid->contains($n) && ! $e->map()->board->hasWall($hex, $n) && $hex->distanceTo(new Hex(0, 0)) > 3) {
                try {
                    $e->act(1, ['type' => 'build_wall', 'hex' => $hex->key(), 'to' => $n->key()]);
                    $built++;
                } catch (RuleViolation) {
                }
            }
        }
    }
    expect($e->barricades)->toHaveCount($max)
        ->and(fn () => $e->act(1, ['type' => 'build_wall', 'hex' => '0,0', 'to' => '1,0']))->toThrow(RuleViolation::class, 'only keep');
});

it('loads a siege saved with a barricade on a tile by giving its gold back', function () {
    $e = siege();
    $d = $e->toArray();
    $d['structures'] = ['2,0' => ['kind' => 'barricade', 'level' => 1, 'spent' => 2]];
    unset($d['barricades']);
    $back = SiegeEngine::fromArray($d, UnitRegistry::default());
    expect($back->structures)->toBe([])->and($back->barricades)->toBe([])->and($back->gold)->toBe($e->gold + 2);
});

it('lets an undefended wave through, costing lives, and plays the wave it showed', function () {
    $e = siege();
    $shown = $e->nextWave();
    $e->act(1, ['type' => 'start_wave']);
    expect($e->wave)->toBe(1)->and($e->last['leaked'])->toBe(count($shown['enemies']))
        ->and($e->lives)->toBe(20 - $e->last['lives_lost'])
        ->and(array_column($e->last['enemies'], 'unit'))->toBe(array_column($shown['enemies'], 'unit'))
        ->and($e->last['lanes'])->toBe($shown['lanes']);
});

it('stops the first wave with a few Towers along its way in, and pays for it', function () {
    $e = siege();
    $e->act(1, ['type' => 'place', 'hex' => '1,0']);
    foreach (['2,0', '0,1', '-1,0'] as $hex) {
        $e->act(1, ['type' => 'build', 'kind' => 'tower', 'hex' => $hex]);
    }
    $gold = $e->gold;
    $e->act(1, ['type' => 'start_wave']);
    expect($e->last['leaked'])->toBe(0)->and($e->lives)->toBe(20)->and($e->gold)->toBe($gold + $e->last['bounty'] + 5)
        ->and($e->last['shots'])->not->toBeEmpty();
});

it('plays the same wave the same way every time, and saves and loads', function () {
    $a = siege(11);
    $a->act(1, ['type' => 'build', 'kind' => 'mine', 'hex' => '3,-3']);
    $a->act(1, ['type' => 'build', 'kind' => 'tower', 'hex' => '3,-2']);
    $b = SiegeEngine::fromArray($a->toArray(), app(UnitRegistry::class));
    $a->act(1, ['type' => 'start_wave']);
    $b->act(1, ['type' => 'start_wave']);
    expect($a->toArray())->toBe($b->toArray());
});

it('sets a Mine off under the first enemy to walk onto it, once a wave', function () {
    $e = siege(3);
    $path = $e->paths()[$e->nextWave()['lanes'][0]];
    $e->act(1, ['type' => 'build', 'kind' => 'mine', 'hex' => $path[2]]);
    $e->act(1, ['type' => 'start_wave']);
    expect($e->last['mines'])->toHaveCount(1)->and($e->last['mines'][0][1])->toBe($path[2]);
});

it('ends when the lives run out, with no winner, and the bot can play a whole siege', function () {
    $e = siege();
    while (! $e->isFinished()) {
        $e->act(1, ['type' => 'start_wave']);
    }
    expect($e->lives)->toBe(0)->and($e->winnerSeat())->toBeNull()->and($e->held())->toBe($e->wave - 1);
    expect(fn () => $e->act(1, ['type' => 'start_wave']))->toThrow(RuleViolation::class);

    $b = siege(5, 'aeronaut');
    $bot = new SiegeBot;
    for ($i = 0; $i < 25 && ! $b->isFinished(); $i++) {
        $bot->act($b);
    }
    expect($b->isFinished())->toBeTrue()->and($b->held())->toBeGreaterThan(5);
});

it('starts a siege from the page and plays it through the site', function () {
    $user = User::factory()->create();
    $this->get(route('siege.index'))->assertOk()->assertInertia(fn (Assert $p) => $p->component('Siege/Index')->has('champions', 8)->where('mine', []));
    $this->actingAs($user)->post(route('siege.start'), ['champion' => 'rootwarden'])->assertRedirect();
    $game = Game::query()->latest('id')->firstOrFail();
    expect($game->game_type)->toBe(Game::TYPE_SIEGE)->and($game->state['champion'])->toBe('rootwarden');

    $this->actingAs($user)->get(route('siege.show', $game))->assertOk()->assertInertia(fn (Assert $p) => $p
        ->component('Siege/Play')->where('siege.wave', 0)->where('siege.lives', 20)->has('siege.next.paths')->where('siege.last_wave', null)->where('last', null));
    $this->actingAs($user)->post(route('siege.actions', $game), ['type' => 'build', 'kind' => 'tower', 'hex' => '0,0'])->assertSessionHasErrors('action');
    $this->actingAs($user)->post(route('siege.actions', $game), ['type' => 'place', 'hex' => '1,0'])->assertSessionHasNoErrors();
    $this->actingAs($user)->post(route('siege.actions', $game), ['type' => 'start_wave'])->assertSessionHasNoErrors();
    $game->refresh();
    expect($game->state['wave'])->toBe(1)->and($game->score)->toBe(1);

    // somebody else's siege is not theirs to see or play
    $this->actingAs(User::factory()->create())->get(route('siege.show', $game))->assertForbidden();
    $this->post(route('siege.start'), ['champion' => 'nobody'])->assertSessionHasErrors('champion');
});

it('lists finished sieges by waves held, and keeps them out of Holdfast pages', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->post(route('siege.start'), ['champion' => 'warden']);
    $game = Game::query()->latest('id')->firstOrFail();
    for ($i = 0; $i < 30 && $game->fresh()->status !== Game::FINISHED; $i++) {
        $this->actingAs($user)->post(route('siege.actions', $game), ['type' => 'start_wave']);
    }
    $game->refresh();
    expect($game->status)->toBe(Game::FINISHED);
    $this->get(route('siege.index'))->assertInertia(fn (Assert $p) => $p->has('best', 1)->where('best.0.name', $user->name)->where('best.0.held', $game->score));
    $this->actingAs($user)->get(route('dashboard'))->assertInertia(fn (Assert $p) => $p->has('matches', 0));
});

it('starts an endless siege, offers boons through the page, and lists it apart', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->post(route('siege.start'), ['champion' => 'warden', 'endless' => true])->assertRedirect();
    $game = Game::query()->latest('id')->firstOrFail();
    expect($game->mode)->toBe('endless')->and($game->state['endless'])->toBeTrue();
    $this->actingAs($user)->get(route('siege.show', $game))->assertInertia(fn (Assert $p) => $p->where('siege.endless', true)->where('siege.offer', null)->where('siege.boons', []));
    // put a boon on offer and take it through the action route
    $state = $game->state;
    $state['offer'] = ['war-chest', 'tithe', 'keen-eyes'];
    $game->update(['state' => $state]);
    $this->actingAs($user)->get(route('siege.show', $game))->assertInertia(fn (Assert $p) => $p->has('siege.offer', 3)->where('siege.offer.0.name', 'War Chest'));
    $this->actingAs($user)->post(route('siege.actions', $game), ['type' => 'start_wave'])->assertSessionHasErrors('action');
    $this->actingAs($user)->post(route('siege.actions', $game), ['type' => 'pick_boon', 'boon' => 'tithe'])->assertSessionHasNoErrors();
    expect($game->fresh()->state['boons'])->toBe(['tithe'])->and($game->fresh()->state['offer'])->toBeNull();
    $this->get(route('siege.index'))->assertInertia(fn (Assert $p) => $p->has('best', 0)->has('best_endless', 0));
});

it('scouts the next wave: what each kind has, the total at stake, and a look at the wave after', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->post(route('siege.start'), ['champion' => 'warden'])->assertRedirect();
    $game = Game::query()->latest('id')->firstOrFail();
    $e = $this->app->make(GameService::class)->engine($game);
    $next = $e->nextWave();
    $this->actingAs($user)->get(route('siege.show', $game))->assertInertia(fn (Assert $p) => $p
        ->where('siege.next.count', count($next['enemies']))
        ->where('siege.next.total_hp', array_sum(array_column($next['enemies'], 'hp')))
        ->where('siege.next.after.wave', 2)->has('siege.next.after.lanes')
        ->has('siege.next.groups.0', fn (Assert $g) => $g->has('hp')->has('armor')->has('speed')->has('leak')->etc()));
    // nothing to look at beyond the last wave
    $last = siege();
    $last->wave = 19;
    expect($last->waveAfter())->toBeNull();
    $last->wave = 18;
    expect($last->waveAfter())->not->toBeNull();
});

it('has a shareable result for a finished siege only, with the work each shooter did and what to try next', function () {
    $user = User::factory()->create(['name' => 'Ada']);
    $this->actingAs($user)->post(route('siege.start'), ['champion' => 'warden'])->assertRedirect();
    $game = Game::query()->latest('id')->firstOrFail();
    $this->get(route('siege.result', $game))->assertNotFound();
    $this->actingAs($user)->post(route('siege.actions', $game), ['type' => 'place', 'hex' => '3,0']);
    for ($i = 0; $i < 40 && $game->fresh()->status !== Game::FINISHED; $i++) {
        $this->actingAs($user)->post(route('siege.actions', $game), ['type' => 'start_wave']);
    }
    auth()->logout();
    $this->get(route('siege.result', $game))->assertInertia(fn (Assert $p) => $p->component('Siege/Result')
        ->where('result.who', 'Ada')->where('result.champion', fn ($n) => is_string($n))->where('result.won', false)
        ->has('result.credit')->has('result.history')->has('result.advice'));
    expect($game->fresh()->state['history'])->not->toBeEmpty();
    // nobody else's siege leaks into the page
    $this->get(route('siege.result', $game))->assertDontSee($user->email);
});
