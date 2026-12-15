<?php

use App\Game\Engine\RuleViolation;
use App\Game\Gauntlet\UnitRegistry;
use App\Game\Siege\SiegeEngine;
use App\Game\Siege\SiegeRules;
use App\Models\Game;
use App\Models\User;
use App\Services\Game\GameService;
use Inertia\Testing\AssertableInertia as Assert;

function coopEngine(): SiegeEngine
{
    $e = new SiegeEngine(3, 'warden', UnitRegistry::default(), SiegeRules::default());
    $e->coop = true;
    $e->gold = 100;

    return $e;
}

it('lets only the host act until a partner joins, then both, and goes alone at once', function () {
    $e = coopEngine();
    expect(fn () => $e->act(2, ['type' => 'build', 'kind' => 'tower', 'hex' => '3,0']))->toThrow(RuleViolation::class);
    $e->act(1, ['type' => 'start_wave']);   // alone: the wave goes at once
    expect($e->wave)->toBe(1);
    $e->join();
    expect($e->present)->toBe(2);
    $e->act(2, ['type' => 'build', 'kind' => 'tower', 'hex' => '3,0']);
    expect($e->structures)->toHaveCount(1);
    expect(fn () => $e->join())->toThrow(RuleViolation::class);
    expect(fn () => (new SiegeEngine(3, 'warden', UnitRegistry::default(), SiegeRules::default()))->join())->toThrow(RuleViolation::class);
});

it('holds a wave until both are ready, and takes the readiness back when the plan changes', function () {
    $e = coopEngine();
    $e->join();
    $e->act(1, ['type' => 'start_wave']);
    expect($e->wave)->toBe(0)->and($e->ready)->toBe([1]);
    $e->act(2, ['type' => 'build', 'kind' => 'tower', 'hex' => '3,0']);
    expect($e->ready)->toBe([]);
    $e->act(2, ['type' => 'start_wave']);
    $e->act(2, ['type' => 'start_wave']);
    expect($e->wave)->toBe(0);
    $e->act(1, ['type' => 'start_wave']);
    expect($e->wave)->toBe(1)->and($e->ready)->toBe([]);
    // it is saved and loads again
    $e->act(1, ['type' => 'start_wave']);
    $again = SiegeEngine::fromArray($e->toArray(), UnitRegistry::default());
    expect($again->coop)->toBeTrue()->and($again->present)->toBe(2)->and($again->ready)->toBe([1]);
    // either of them can give the siege up
    $e->quit(2);
    expect($e->isFinished())->toBeTrue();
});

it('starts a co-op siege, lets a second person join from the link, and keeps others out', function () {
    $host = User::factory()->create(['name' => 'Ada']);
    $this->actingAs($host)->post(route('siege.coop'), ['champion' => 'marksman'])->assertRedirect();
    $game = Game::query()->latest('id')->firstOrFail();
    expect($game->mode)->toBe('coop')->and($game->max_players)->toBe(2);
    $this->actingAs($host)->get(route('siege.show', $game))->assertInertia(fn (Assert $p) => $p->where('siege.coop.present', 1)->where('siege.coop.you', 1)->where('siege.coop.invite', route('siege.join', $game)));
    auth()->logout();
    $this->app['auth']->forgetGuards();
    $guest = User::factory()->create(['name' => 'Bo']);
    $this->actingAs($guest)->get(route('siege.show', $game))->assertForbidden();
    $this->actingAs($guest)->get(route('siege.join', $game))->assertInertia(fn (Assert $p) => $p->component('Siege/Join')->where('host', 'Ada')->where('open', true));
    $this->actingAs($guest)->post(route('siege.join.store', $game), ['name' => 'Bo'])->assertRedirect(route('siege.show', $game));
    expect($game->fresh()->seats)->toHaveCount(2)->and($game->fresh()->state['present'])->toBe(2);
    $this->actingAs($guest)->get(route('siege.show', $game))->assertInertia(fn (Assert $p) => $p->where('siege.coop.you', 2)->where('siege.coop.invite', null));
    $this->actingAs($guest)->post(route('siege.actions', $game), ['type' => 'place', 'hex' => '3,0'])->assertSessionHasNoErrors();
    $this->actingAs($host)->get(route('siege.show', $game))->assertInertia(fn (Assert $p) => $p->where('siege.champion_hex', '3,0'));
    // a third person cannot take a seat, and a solo siege has no invite page
    $third = User::factory()->create();
    $this->actingAs($third)->post(route('siege.join.store', $game), ['name' => 'Cy'])->assertSessionHasErrors('name');
    $this->actingAs($host)->post(route('siege.start'), ['champion' => 'warden']);
    $solo = Game::query()->where('mode', 'standard')->latest('id')->firstOrFail();
    $this->actingAs($third)->get(route('siege.join', $solo))->assertNotFound();
    expect(app(GameService::class)->joinSiege($solo, 'X'))->toBeNull();
});

it('keeps co-op sieges off the boards and the solo lists', function () {
    $host = User::factory()->create();
    $this->actingAs($host)->post(route('siege.coop'), ['champion' => 'warden']);
    $game = Game::query()->latest('id')->firstOrFail();
    $game->update(['status' => Game::FINISHED, 'score' => 12]);
    $this->get(route('siege.index'))->assertInertia(fn (Assert $p) => $p->has('best', 0)->has('best_endless', 0));
});
