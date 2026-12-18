<?php

use App\Game\Engine\RuleViolation;
use App\Game\Gauntlet\UnitRegistry;
use App\Game\Hex\Hex;
use App\Game\Hex\HexGrid;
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

it('holds a wave until both are ready, and keeps a seat ready through anything built, until it takes it back', function () {
    $e = coopEngine();
    $e->join();
    $e->act(1, ['type' => 'start_wave']);
    expect($e->wave)->toBe(0)->and($e->ready)->toBe([1]);
    $e->act(2, ['type' => 'build', 'kind' => 'tower', 'hex' => '3,0']);
    expect($e->ready)->toBe([1]);   // building does not reset anyone
    $e->act(1, ['type' => 'unready']);
    expect($e->ready)->toBe([]);
    $e->act(1, ['type' => 'start_wave']);
    $e->act(2, ['type' => 'start_wave']);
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
    expect($game->mode)->toBe('coop')->and($game->max_players)->toBe(6);
    $this->actingAs($host)->get(route('siege.show', $game))->assertInertia(fn (Assert $p) => $p->where('siege.coop.present', 1)->where('siege.coop.you', 1)->where('siege.coop.invite', route('siege.join', $game)));
    auth()->logout();
    $this->app['auth']->forgetGuards();
    $guest = User::factory()->create(['name' => 'Bo']);
    $this->actingAs($guest)->get(route('siege.show', $game))->assertForbidden();
    $this->actingAs($guest)->get(route('siege.join', $game))->assertInertia(fn (Assert $p) => $p->component('Siege/Join')->where('host', 'Ada')->where('open', true));
    $this->actingAs($guest)->post(route('siege.join.store', $game), ['name' => 'Bo', 'champion' => 'aeronaut'])->assertRedirect(route('siege.show', $game));
    expect($game->fresh()->seats)->toHaveCount(2)->and($game->fresh()->state['present'])->toBe(2);
    // nobody builds until the host begins
    $this->actingAs($guest)->post(route('siege.actions', $game), ['type' => 'place', 'hex' => '3,0'])->assertSessionHasErrors();
    $this->actingAs($guest)->post(route('siege.actions', $game), ['type' => 'begin'])->assertSessionHasErrors();
    $this->actingAs($host)->post(route('siege.actions', $game), ['type' => 'begin'])->assertSessionHasNoErrors();
    $this->actingAs($guest)->get(route('siege.show', $game))->assertInertia(fn (Assert $p) => $p->where('siege.coop.you', 2)->where('siege.coop.invite', null));
    $this->actingAs($guest)->post(route('siege.actions', $game), ['type' => 'place', 'hex' => '3,0'])->assertSessionHasNoErrors();
    $this->actingAs($host)->get(route('siege.show', $game))->assertInertia(fn (Assert $p) => $p->where('siege.champion_hex', null)->where('siege.partners.0.hex', '3,0'));
    // once it has begun a third person cannot take a seat, and a solo siege has no invite page
    $third = User::factory()->create();
    $this->actingAs($third)->post(route('siege.join.store', $game), ['name' => 'Cy', 'champion' => 'warden'])->assertSessionHasErrors('name');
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

it('gives the partner their own Champion and purse, and keeps the two apart', function () {
    $e = coopEngine();
    $e->gold = 40;
    $e->act(1, ['type' => 'build', 'kind' => 'tower', 'hex' => '2,1']);
    $e->wave = 2;
    $e->join('aeronaut');
    expect($e->seats()[2]['champion'])->toBe('aeronaut')->and($e->seats()[2]['gold'])->toBe((int) SiegeRules::default()->d['gold'] + 2 * (int) SiegeRules::default()->d['wave_bonus']);
    $host = $e->seats()[1]['gold'];
    $e->act(2, ['type' => 'build', 'kind' => 'tower', 'hex' => '4,-1']);
    expect($e->seats()[1]['gold'])->toBe($host)->and($e->seats()[2]['gold'])->toBeLessThan((int) SiegeRules::default()->d['gold'] + 10)
        ->and($e->structures['4,-1']['owner'])->toBe(2)->and($e->structures['2,1']['owner'])->toBe(1);
    // each moves their own Champion, and neither can take the other's tile
    $e->act(1, ['type' => 'place', 'hex' => '3,0']);
    expect(fn () => $e->act(2, ['type' => 'place', 'hex' => '3,0']))->toThrow(RuleViolation::class, 'taken');
    $e->act(2, ['type' => 'place', 'hex' => '3,-2']);
    expect($e->seats()[1]['hex'])->toBe('3,0')->and($e->seats()[2]['hex'])->toBe('3,-2')->and($e->actor)->toBe(1);
    // both Champions shoot, each as their own
    $champions = collect($e->defenders())->where('champion', true);
    expect($champions)->toHaveCount(2)->and($champions->pluck('perk')->all())->toBe([SiegeRules::default()->champion('warden')['perk'], SiegeRules::default()->champion('aeronaut')['perk']]);
    expect(fn () => $e->act(1, ['type' => 'build', 'kind' => 'tower', 'hex' => '3,-2']))->toThrow(RuleViolation::class, 'taken');
});

it('arms and rests each Champion\'s ability on its own, and aims them separately', function () {
    $e = coopEngine();
    $e->join('graviton');
    $e->act(1, ['type' => 'place', 'hex' => '3,0']);
    $e->act(2, ['type' => 'place', 'hex' => '3,-2']);
    $e->act(2, ['type' => 'arm_ability']);
    expect($e->seats()[1]['armed'])->toBeFalse()->and($e->seats()[2]['armed'])->toBeTrue();
    $armed = collect($e->defenders())->where('champion', true)->map(fn (array $d) => $d['ability'] !== null)->values()->all();
    expect($armed)->toBe([false, true]);
    $e->act(1, ['type' => 'set_target', 'hex' => '3,0', 'mode' => 'last']);
    $e->act(2, ['type' => 'set_target', 'hex' => '3,-2', 'mode' => 'strongest']);
    expect(collect($e->defenders())->where('champion', true)->pluck('target')->all())->toBe(['last', 'strongest']);
    $again = SiegeEngine::fromArray($e->toArray(), UnitRegistry::default());
    expect($again->seats())->toBe($e->seats())->and($again->targets)->toBe($e->targets);
});

it('shares a wave\'s bounty, pays each their own bonus and Depot income, and tells each their own numbers', function () {
    $e = coopEngine();
    $e->join('marksman');
    $e->act(1, ['type' => 'build', 'kind' => 'depot', 'hex' => '2,1']);
    $e->act(2, ['type' => 'place', 'hex' => '3,-2']);
    [$g1, $g2] = [$e->seats()[1]['gold'], $e->seats()[2]['gold']];
    $e->act(1, ['type' => 'start_wave']);
    $e->act(2, ['type' => 'start_wave']);
    $bonus = (int) SiegeRules::default()->d['wave_bonus'];
    $depot = (int) $e->rules()->level('depot', 1)['income'];
    $bounty = $e->last['bounty'];
    expect($e->seats()[1]['gold'] - $g1)->toBe(intdiv($bounty, 2) + $bounty % 2 + $bonus + $depot)->and($e->seats()[2]['gold'] - $g2)->toBe(intdiv($bounty, 2) + $bonus);
    expect($e->last['earned'])->toBe($e->seats()[1]['gold'] - $g1)->and($e->last['earned_by'][2])->toBe($e->seats()[2]['gold'] - $g2);
});

it('loads a co-op siege saved before the partner had their own Champion', function () {
    $e = coopEngine();
    $e->join('graviton');
    $old = $e->toArray();
    unset($old['partners']);
    $again = SiegeEngine::fromArray($old, UnitRegistry::default());
    expect($again->present)->toBe(2)->and($again->seatData[2]['champion'])->toBe('warden')->and($again->seatData[2]['hex'])->toBeNull();
});

it('keeps a lobby open until the host begins, then lays the board out for the defenders who came', function (int $defenders, int $radius) {
    $e = coopEngine();
    $e->open = true;
    for ($i = 2; $i <= $defenders; $i++) {
        $e->join();
    }
    expect(fn () => $e->act(1, ['type' => 'place', 'hex' => '3,0']))->toThrow(RuleViolation::class, 'not begun');
    if ($defenders > 1) {
        expect(fn () => $e->act(2, ['type' => 'begin']))->toThrow(RuleViolation::class, 'host');
    }
    $e->act(1, ['type' => 'begin']);
    expect($e->open)->toBeFalse()->and($e->map()->radius)->toBe($radius);
    expect(fn () => $e->act(1, ['type' => 'begin']))->toThrow(RuleViolation::class, 'begun');
    $e->act($defenders, ['type' => 'place', 'hex' => '3,0']);
    // saved and loaded, it keeps its size
    expect(SiegeEngine::fromArray($e->toArray(), UnitRegistry::default())->map()->radius)->toBe($radius);
})->with([[1, 6], [3, 6], [4, 6], [5, 7], [6, 8]]);

it('seats up to six defenders, each with their own Champion, purse and aim, and no more', function () {
    $e = coopEngine();
    $e->open = true;
    foreach (['marksman', 'shade', 'graviton', 'revenant', 'rootwarden'] as $c) {
        $e->join($c);
    }
    expect($e->present)->toBe(6)->and($e->hasRoom())->toBeFalse();
    expect(fn () => $e->join())->toThrow(RuleViolation::class);
    $e->act(1, ['type' => 'begin']);
    $free = collect(HexGrid::hexagon(3)->cells())->filter(fn (Hex $h) => $h->distanceTo(new Hex(0, 0)) >= 2 && $e->map()->buildable($h))->map(fn (Hex $h) => $h->key())->take(6)->values();
    foreach ($free as $i => $hex) {
        $e->act($i + 1, ['type' => 'place', 'hex' => $hex]);
        $e->act($i + 1, ['type' => 'set_target', 'hex' => $hex, 'mode' => 'last']);
    }
    expect(collect($e->defenders())->where('champion', true))->toHaveCount(6)
        ->and(array_keys($e->targets))->toBe(['champion', 'champion2', 'champion3', 'champion4', 'champion5', 'champion6']);
    $again = SiegeEngine::fromArray($e->toArray(), UnitRegistry::default());
    expect($again->seats())->toBe($e->seats())->and($again->present)->toBe(6);
    // everyone must be ready for the wave to go
    foreach (range(1, 5) as $seat) {
        $e->act($seat, ['type' => 'start_wave']);
    }
    expect($e->wave)->toBe(0);
    $e->act(6, ['type' => 'start_wave']);
    expect($e->wave)->toBe(1);
});

it('makes the enemy tougher for every defender beyond two', function () {
    $hp = function (int $defenders): int {
        $e = coopEngine();
        $e->open = true;
        for ($i = 2; $i <= $defenders; $i++) {
            $e->join();
        }

        return array_sum(array_column($e->nextWave()['enemies'], 'hp'));
    };
    expect($hp(2))->toBe($hp(1))->and($hp(4))->toBeGreaterThan($hp(2))->and($hp(6))->toBeGreaterThan($hp(4));
});

it('keeps every lane open to the core on every board size', function (int $defenders) {
    $e = coopEngine();
    $e->open = true;
    for ($i = 2; $i <= $defenders; $i++) {
        $e->join();
    }
    $e->act(1, ['type' => 'begin']);
    $map = $e->map();
    foreach ($map->spawns() as $corner) {
        expect($map->distances($e->blocked(), $e->edges())[$corner->key()] ?? null)->not->toBeNull();
    }
})->with([1, 5, 6]);

it('lets the host take a silent defender off a plain co-op siege, and nobody else', function () {
    $e = coopEngine();
    $e->open = true;
    foreach (['marksman', 'shade'] as $c) {
        $e->join($c);
    }
    $e->act(1, ['type' => 'begin']);
    expect(fn () => $e->act(2, ['type' => 'remove', 'seat' => 3]))->toThrow(RuleViolation::class)
        ->and(fn () => $e->act(1, ['type' => 'remove', 'seat' => 1]))->toThrow(RuleViolation::class);
    $e->act(1, ['type' => 'start_wave']);
    $e->act(2, ['type' => 'start_wave']);
    expect($e->wave)->toBe(0);
    $e->act(1, ['type' => 'remove', 'seat' => 3]);
    expect($e->activeSeats())->toBe([1, 2])->and(collect($e->notes)->last()['kind'])->toBe('removed');
    // the two who are left are ready: the wave goes without the one who was removed
    $e->act(1, ['type' => 'start_wave']);
    $e->act(2, ['type' => 'start_wave']);
    expect($e->wave)->toBe(1);
    expect(fn () => $e->act(3, ['type' => 'start_wave']))->toThrow(RuleViolation::class, 'not your');
    // a Lapse has no such door: the table votes
    $l = coopEngine();
    $l->lapse = $l->open = true;
    $l->join();
    $l->join();
    $l->join();
    $l->act(1, ['type' => 'begin']);
    expect(fn () => $l->act(1, ['type' => 'remove', 'seat' => 3]))->toThrow(RuleViolation::class);
});
