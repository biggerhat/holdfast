<?php

use App\Events\GameUpdated;
use App\Game\Board\Board;
use App\Game\Engine\RuleViolation;
use App\Game\Gauntlet\UnitRegistry;
use App\Game\Hex\Hex;
use App\Game\Siege\SiegeEngine;
use App\Game\Siege\SiegeRules;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Game;
use App\Models\User;
use App\Services\Game\GameService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event as Events;
use Inertia\Testing\AssertableInertia as Assert;

/** A Lapse of $seats defenders, begun, with the roles fixed: seats in $plants are plants. */
function lapseEngine(int $seats = 5, array $plants = [3], ?SiegeRules $rules = null): SiegeEngine
{
    $e = new SiegeEngine(3, 'warden', UnitRegistry::default(), $rules ?? SiegeRules::default());
    $e->coop = true;
    $e->lapse = true;
    $e->open = true;
    for ($i = 2; $i <= $seats; $i++) {
        $e->join();
    }
    $e->act(1, ['type' => 'begin']);
    $e->roles = array_combine(range(1, $seats), array_map(fn (int $s) => in_array($s, $plants, true) ? 'plant' : 'defender', range(1, $seats)));

    return $e;
}

/** Everyone still at the table sends the wave (before a vote wave, whoever has not voted abstains: the table has to vote). */
function sendWave(SiegeEngine $e): void
{
    foreach ($e->activeSeats() as $seat) {
        if ($e->voteWave() && ! $e->voted($seat)) {
            $e->act($seat, ['type' => 'abstain']);
        }
        $e->act($seat, ['type' => 'start_wave']);
    }
}

it('needs three defenders, deals the plants at random and keeps the roles when saved', function () {
    $e = new SiegeEngine(3, 'warden', UnitRegistry::default(), SiegeRules::default());
    $e->coop = $e->lapse = $e->open = true;
    $e->join();
    expect(fn () => $e->act(1, ['type' => 'begin']))->toThrow(RuleViolation::class, 'at least 3');
    foreach ([3 => 1, 4 => 1, 5 => 2, 6 => 2, 8 => 3] as $seats => $plants) {
        $t = new SiegeEngine(3, 'warden', UnitRegistry::default(), SiegeRules::default());
        $t->coop = $t->lapse = $t->open = true;
        for ($i = 2; $i <= $seats; $i++) {
            $t->join();
        }
        $t->act(1, ['type' => 'begin']);
        expect(array_count_values($t->roles)['plant'])->toBe($plants)->and($t->roles)->toHaveCount($seats);
    }
    $again = SiegeEngine::fromArray($t->toArray(), UnitRegistry::default());
    expect($again->roles)->toBe($t->roles)->and($again->lapse)->toBeTrue()->and($again->map()->radius)->toBe(9);
});

it('expels whoever more than half the table names, and tells everyone what they were', function () {
    $e = lapseEngine(5, [3]);
    $e->wave = 2;   // the next wave is the third: a vote wave
    $gold = $e->seats()[1]['gold'];
    foreach ([1, 2, 4] as $by) {
        $e->act($by, ['type' => 'vote', 'seat' => 3]);
    }
    sendWave($e);
    expect($e->out)->toBe([3 => 'plant'])->and($e->activeSeats())->toBe([1, 2, 4, 5])->and($e->ballots)->toBe([]);
    expect($e->last['expelled'])->toBe(['seat' => 3, 'role' => 'plant']);
    // the table is paid for catching one
    expect($e->seats()[1]['gold'])->toBeGreaterThanOrEqual($gold + (int) $e->rules()->d['lapse']['expel_bonus']);
    // the one who went has no say in when the wave goes
    expect(fn () => $e->act(3, ['type' => 'start_wave']))->toThrow(RuleViolation::class, 'out of the siege');
});

it('expels nobody on a split table, and counts every vote afresh', function () {
    $e = lapseEngine(5, [3]);
    $e->wave = 2;
    $e->act(1, ['type' => 'vote', 'seat' => 2]);
    $e->act(2, ['type' => 'vote', 'seat' => 1]);
    $e->act(4, ['type' => 'vote', 'seat' => 2]);   // two of five: not more than half
    sendWave($e);
    expect($e->out)->toBe([])->and($e->ballots)->toBe([])->and($e->abstained)->toBe([]);
    // the next wave is not a vote wave: there is nothing to vote on until the sixth
    expect(fn () => $e->act(1, ['type' => 'vote', 'seat' => 2]))->toThrow(RuleViolation::class, 'no vote before this wave');
    $e->wave = 5;
    expect(fn () => $e->act(1, ['type' => 'vote', 'seat' => 1]))->toThrow(RuleViolation::class, 'another');
    $e->act(1, ['type' => 'vote', 'seat' => 2]);
    $e->act(1, ['type' => 'vote', 'seat' => 0]);
    expect($e->ballots)->toBe([]);
});

it('removes a defender named by mistake too, as a ghost who can still build and vote on boons', function () {
    $e = lapseEngine(4, [4]);
    $e->wave = 2;
    foreach ([1, 3, 4] as $by) {
        $e->act($by, ['type' => 'vote', 'seat' => 2]);
    }
    sendWave($e);
    expect($e->out)->toBe([2 => 'defender'])->and($e->activeSeats())->toBe([1, 3, 4])
        ->and($e->history[0]['expelled'])->toBe(['seat' => 2, 'role' => 'defender'])->and($e->isGhost(2))->toBeTrue();
    // a ghost has no Champion and no say on who goes or when the wave does, but it keeps its purse and may build
    foreach ([['place', ['hex' => '3,0']], ['arm_ability', []], ['start_wave', []], ['vote', ['seat' => 1]], ['abstain', []]] as [$type, $extra]) {
        expect(fn () => $e->act(2, ['type' => $type, ...$extra]))->toThrow(RuleViolation::class, 'out of the siege');
    }
    $e->seatData[2]['gold'] = 100;
    $e->act(2, ['type' => 'build', 'kind' => 'tower', 'hex' => '3,0']);
    expect($e->structures['3,0']['owner'])->toBe(2)->and($e->seats()[2]['hex'])->toBeNull();
});

it('gives the siege to the plants only once they outnumber the defenders left', function () {
    $e = lapseEngine(5, [4, 5]);   // three defenders, two plants
    $e->quit(2);
    expect($e->isFinished())->toBeFalse();   // two against two is not enough
    $e->quit(3);
    expect($e->isFinished())->toBeTrue()->and($e->side())->toBe('plants')->and($e->winningSeats())->toBe([4, 5]);
});

it('is twelve waves long, and the defenders may win as soon as every plant is out when the rules say so', function () {
    $e = lapseEngine(5, [3]);
    expect($e->totalWaves())->toBe(12);
    $e->wave = 12;
    expect($e->isFinished())->toBeTrue()->and($e->side())->toBe('defenders');
    $quick = lapseEngine(5, [3]);
    $quick->quit(3);
    expect($quick->isFinished())->toBeFalse();
    $rules = SiegeRules::default()->with(['lapse' => [...SiegeRules::default()->d['lapse'], 'win_when_plants_caught' => true]]);
    $e2 = lapseEngine(5, [3], $rules);
    $e2->quit(3);
    expect($e2->isFinished())->toBeTrue()->and($e2->side())->toBe('defenders');
});

it('gives it to the defenders, every one of them, when the core holds', function () {
    $e = lapseEngine(5, [3]);
    $e->wave = $e->totalWaves();
    expect($e->isFinished())->toBeTrue()->and($e->side())->toBe('defenders')->and($e->winningSeats())->toBe([1, 2, 4, 5]);
    $dead = lapseEngine(5, [3]);
    $dead->lives = 0;
    expect($dead->side())->toBe('plants')->and($dead->winningSeats())->toBe([3]);
});

it('lets a plant jam one tower a wave, quietly, and only a plant', function () {
    $e = lapseEngine(5, [3]);
    $e->gold = 200;
    $e->act(1, ['type' => 'build', 'kind' => 'tower', 'hex' => '2,1']);
    expect(fn () => $e->act(2, ['type' => 'jam', 'hex' => '2,1']))->toThrow(RuleViolation::class);
    $e->act(1, ['type' => 'place', 'hex' => '1,-2']);
    $e->act(3, ['type' => 'jam', 'hex' => '2,1']);
    expect($e->jammed)->toBe(['2,1' => true]);
    expect(fn () => $e->act(3, ['type' => 'jam', 'hex' => '2,1']))->toThrow(RuleViolation::class, 'enough');
    expect(fn () => $e->act(3, ['type' => 'jam', 'hex' => '0,3']))->toThrow(RuleViolation::class);
    $e->ready = [];
    sendWave($e);
    // it held its fire, and the table is told only that a tower went quiet
    expect($e->credit['tower'] ?? 0)->toBe(0)->and($e->last['jammed'])->toBe(['2,1'])->and($e->jammed)->toBe([])->and($e->sabotaged)->toBe([]);
    // the next wave it shoots again
    $e->act(3, ['type' => 'jam', 'hex' => '2,1']);
    expect($e->sabotaged)->toBe([3]);
});

it('does not let a jam take back the others\' readiness', function () {
    $e = lapseEngine(5, [3]);
    $e->gold = 100;
    $e->act(1, ['type' => 'build', 'kind' => 'tower', 'hex' => '2,1']);
    $e->act(2, ['type' => 'start_wave']);
    $e->act(3, ['type' => 'jam', 'hex' => '2,1']);
    expect($e->ready)->toBe([2]);
});

it('lets a plant skim gold from another defender, and tells only the victim', function () {
    $e = lapseEngine(5, [3]);
    [$victim, $thief] = [$e->seats()[2]['gold'], $e->seats()[3]['gold']];
    $e->act(3, ['type' => 'skim', 'seat' => 2]);
    $took = (int) $e->rules()->d['lapse']['skim_gold'];
    expect($e->seats()[2]['gold'])->toBe($victim - $took)->and($e->seats()[3]['gold'])->toBe($thief + $took)->and($e->skims)->toBe([2 => $took]);
    expect(fn () => $e->act(3, ['type' => 'skim', 'seat' => 4]))->toThrow(RuleViolation::class, 'enough');
    expect(fn () => $e->act(1, ['type' => 'skim', 'seat' => 2]))->toThrow(RuleViolation::class);
});

it('lets a defender leave without ending the siege for the rest', function () {
    $e = lapseEngine(5, [3]);
    $e->quit(2);
    expect($e->isFinished())->toBeFalse()->and($e->out)->toBe([2 => 'defender'])->and($e->activeSeats())->toBe([1, 3, 4, 5]);
    sendWave($e);
    expect($e->wave)->toBe(1);
});

it('is played through the pages: your own role only, and the plants know each other', function () {
    $users = collect(['Ada', 'Bo', 'Cy', 'Di'])->map(fn (string $n) => User::factory()->create(['name' => $n]));
    $this->actingAs($users[0])->post(route('siege.lapse'), ['champion' => 'warden'])->assertRedirect();
    $game = Game::query()->latest('id')->firstOrFail();
    expect($game->mode)->toBe('lapse')->and($game->max_players)->toBe(8);
    foreach ([1, 2, 3] as $i) {
        auth()->logout();
        $this->app['auth']->forgetGuards();
        $this->actingAs($users[$i])->post(route('siege.join.store', $game), ['name' => $users[$i]->name, 'champion' => 'marksman'])->assertRedirect();
    }
    $this->actingAs($users[1])->post(route('siege.actions', $game), ['type' => 'begin'])->assertSessionHasErrors();
    $this->actingAs($users[0])->post(route('siege.actions', $game), ['type' => 'begin'])->assertSessionHasNoErrors();
    $roles = $game->fresh()->state['roles'];
    expect($roles)->toHaveCount(4)->and(array_count_values($roles)['plant'])->toBe(1);
    foreach ($users as $i => $u) {
        $seat = $i + 1;
        $this->actingAs($u)->get(route('siege.show', $game))->assertInertia(function (Assert $p) use ($roles, $seat) {
            $p->where('siege.lapse.you', $roles[$seat]);
            // nobody else's role is in the page, and a defender is not told who the plant is
            $p->where('siege.lapse.plants', $roles[$seat] === 'plant' ? [$seat] : null);
            $p->where('siege.partners.0.role', null)->where('siege.partners.1.role', null)->where('siege.partners.2.role', null);
            // nor is anyone's purse but your own: a skim would show in it
            $p->where('siege.partners.0.gold', null)->where('siege.partners.1.gold', null)->where('siege.partners.2.gold', null);
        });
    }
    // after a wave, the report carries only the viewer's own numbers, not the table's
    foreach ($users as $u) {
        $this->actingAs($u)->post(route('siege.actions', $game), ['type' => 'start_wave'])->assertSessionHasNoErrors();
    }
    $props = $this->actingAs($users[1])->get(route('siege.show', $game))->viewData('page')['props'];
    $json = json_encode([$props['siege'], $props['last']]);   // the replay is a prop of its own
    expect($json)->not->toContain('earned_by')->not->toContain('income_by')->not->toContain('"golds"');
});

it('counts a won Lapse for every seat on the winning side', function () {
    $e = lapseEngine(5, [3]);
    $e->wave = $e->totalWaves();
    $game = new Game(['game_type' => Game::TYPE_SIEGE, 'state' => $e->toArray()]);
    expect($game->seatWon(1))->toBeTrue()->and($game->seatWon(5))->toBeTrue()->and($game->seatWon(3))->toBeFalse();
    expect(app(GameService::class))->not->toBeNull();
});

it('records who came and went, what a wave did and what a vote decided, for the table log', function () {
    $e = lapseEngine(5, [3]);
    expect(collect($e->notes)->where('kind', 'joined')->pluck('seat')->all())->toBe([2, 3, 4, 5]);
    $e->quit(2);
    expect(end($e->notes))->toBe(['wave' => 0, 'seat' => 2, 'kind' => 'left']);
    $e->wave = 2;
    foreach ([1, 4, 5] as $by) {
        $e->act($by, ['type' => 'vote', 'seat' => 3]);
    }
    sendWave($e);
    expect($e->history[0]['expelled'])->toBe(['seat' => 3, 'role' => 'plant'])->and($e->history[0]['jammed'])->toBe([]);
});

it('keeps a plant\'s name out of everything the table is told', function () {
    $e = lapseEngine(6, [3, 4]);
    $e->gold = 100;
    $e->act(1, ['type' => 'build', 'kind' => 'tower', 'hex' => '2,1']);
    $e->act(3, ['type' => 'jam', 'hex' => '2,1']);
    $e->act(4, ['type' => 'skim', 'seat' => 5]);
    sendWave($e);
    $told = json_encode([$e->history, $e->notes, $e->last['jammed'], $e->last['expelled']]);
    expect($told)->not->toContain('plant')->and($told)->not->toContain('skim')->and($e->history[0]['jammed'])->toBe(['2,1']);
});

it('turns away a seat that quit, even with a hand-made request, and lets a ghost plant go on sabotaging', function () {
    $e = lapseEngine(5, [3, 4]);
    $e->quit(2);
    foreach ([['vote', ['seat' => 1]], ['skim', ['seat' => 1]], ['build', ['kind' => 'tower', 'hex' => '3,0']]] as [$type, $extra]) {
        expect(fn () => $e->act(2, ['type' => $type, ...$extra]))->toThrow(RuleViolation::class, 'This is not your siege.');
    }
    // voted out, a plant is a ghost but still a plant: it may skim
    $e->wave = 2;
    foreach ([1, 5] as $by) {
        $e->act($by, ['type' => 'vote', 'seat' => 3]);
    }
    $e->act(4, ['type' => 'vote', 'seat' => 3]);
    sendWave($e);
    expect($e->out)->toHaveKey(3)->and($e->isGhost(3))->toBeTrue();
    expect(fn () => $e->act(3, ['type' => 'vote', 'seat' => 1]))->toThrow(RuleViolation::class, 'out of the siege');
    $e->act(3, ['type' => 'skim', 'seat' => 1]);
});

it('only lets a plant jam a tower that shoots', function () {
    $e = lapseEngine(4, [2]);
    $e->act(1, ['type' => 'build', 'kind' => 'depot', 'hex' => '2,1']);
    expect(fn () => $e->act(2, ['type' => 'jam', 'hex' => '2,1']))->toThrow(RuleViolation::class, 'Only a tower that shoots can be jammed.');
    expect(fn () => $e->act(2, ['type' => 'jam', 'hex' => '5,5']))->toThrow(RuleViolation::class);
});

it('does not announce a plant\'s sabotage, so no client reloads at that moment, but does announce a ready', function () {
    $users = collect(['Ada', 'Bo', 'Cy'])->map(fn (string $n) => User::factory()->create(['name' => $n]));
    $this->actingAs($users[0])->post(route('siege.lapse'), ['champion' => 'warden']);
    $game = Game::query()->latest('id')->firstOrFail();
    foreach ([1, 2] as $i) {
        auth()->logout();
        $this->app['auth']->forgetGuards();
        $this->actingAs($users[$i])->post(route('siege.join.store', $game), ['name' => $users[$i]->name, 'champion' => 'marksman']);
    }
    $this->actingAs($users[0])->post(route('siege.actions', $game), ['type' => 'begin']);
    $roles = $game->fresh()->state['roles'];
    $plant = array_search('plant', $roles, true);
    $victim = $plant === 1 ? 2 : 1;

    Events::fake([GameUpdated::class]);
    $this->actingAs($users[$plant - 1])->post(route('siege.actions', $game), ['type' => 'skim', 'seat' => $victim])->assertSessionHasNoErrors();
    Events::assertNotDispatched(GameUpdated::class);
    $this->actingAs($users[$victim - 1])->post(route('siege.actions', $game), ['type' => 'start_wave'])->assertSessionHasNoErrors();
    Events::assertDispatched(GameUpdated::class);
});

it('sends the replay as a prop of its own, which a reload for the rest leaves out, and a poll can ask for the version alone', function () {
    $users = collect(['Ada', 'Bo', 'Cy'])->map(fn (string $n) => User::factory()->create(['name' => $n]));
    $this->actingAs($users[0])->post(route('siege.lapse'), ['champion' => 'warden']);
    $game = Game::query()->latest('id')->firstOrFail();
    foreach ([1, 2] as $i) {
        auth()->logout();
        $this->app['auth']->forgetGuards();
        $this->actingAs($users[$i])->post(route('siege.join.store', $game), ['name' => $users[$i]->name, 'champion' => 'marksman']);
    }
    $this->actingAs($users[0])->post(route('siege.actions', $game), ['type' => 'begin']);
    foreach ($users as $u) {
        $this->actingAs($u)->post(route('siege.actions', $game), ['type' => 'start_wave']);
    }
    $version = app(HandleInertiaRequests::class)->version(request());
    $partial = fn (string $only) => $this->actingAs($users[1])->get(route('siege.show', $game), [
        'X-Inertia' => 'true', 'X-Inertia-Version' => (string) $version, 'X-Inertia-Partial-Component' => 'Siege/Play', 'X-Inertia-Partial-Data' => $only,
    ])->assertOk()->json('props');

    $full = $this->actingAs($users[1])->get(route('siege.show', $game))->viewData('page')['props'];
    expect($full['last']['wave'])->toBe(1)->and($full['siege']['last_wave'])->toBe(1)->and($full['siege'])->not->toHaveKey('last');

    $siege = $partial('siege');
    expect($siege)->toHaveKey('siege')->not->toHaveKey('last')->not->toHaveKey('sync')->and($siege['siege']['last_wave'])->toBe(1);
    expect($partial('last')['last']['wave'])->toBe(1);
    expect($partial('sync')['sync'])->toBe(['version' => $game->fresh()->version])->and($partial('sync'))->not->toHaveKey('siege');
});

it('works out the scout once for a version of the game, whoever asks', function () {
    $users = collect(['Ada', 'Bo', 'Cy'])->map(fn (string $n) => User::factory()->create(['name' => $n]));
    $this->actingAs($users[0])->post(route('siege.lapse'), ['champion' => 'warden']);
    $game = Game::query()->latest('id')->firstOrFail();
    foreach ([1, 2] as $i) {
        auth()->logout();
        $this->app['auth']->forgetGuards();
        $this->actingAs($users[$i])->post(route('siege.join.store', $game), ['name' => $users[$i]->name, 'champion' => 'marksman']);
    }
    $this->actingAs($users[0])->post(route('siege.actions', $game), ['type' => 'begin']);
    $game->refresh();
    $key = "siege:{$game->uuid}:v{$game->version}:scout";
    Cache::forget($key);
    $first = $this->actingAs($users[0])->get(route('siege.show', $game))->viewData('page')['props']['siege']['next'];
    expect(Cache::has($key))->toBeTrue();
    $second = $this->actingAs($users[1])->get(route('siege.show', $game))->viewData('page')['props']['siege']['next'];
    expect($second)->toBe($first);
});

it('asks the whole table to vote or abstain before every third wave, and not before the others', function () {
    $e = lapseEngine(5, [3]);
    expect($e->voteWave())->toBeFalse();
    $e->act(1, ['type' => 'start_wave']);   // wave 1 needs no vote
    expect($e->ready)->toBe([1]);
    $e->wave = 2;
    expect($e->voteWave())->toBeTrue();
    expect(fn () => $e->act(2, ['type' => 'start_wave']))->toThrow(RuleViolation::class, 'votes before this wave');
    $e->act(2, ['type' => 'abstain']);
    expect($e->voted(2))->toBeTrue()->and($e->ballots)->toBe([]);
    $e->act(2, ['type' => 'start_wave']);
    // naming someone takes the abstention back, and withdrawing the name leaves them not having voted
    $e->act(2, ['type' => 'vote', 'seat' => 4]);
    expect($e->abstained)->toBe([])->and($e->ballots)->toBe([2 => 4]);
    $e->act(2, ['type' => 'vote', 'seat' => 0]);
    expect($e->voted(2))->toBeFalse();
    // an abstention is not a vote against anyone: three of five abstaining and two naming one seat expels nobody
    $e->act(1, ['type' => 'vote', 'seat' => 4]);
    $e->act(2, ['type' => 'vote', 'seat' => 4]);
    sendWave($e);
    expect($e->out)->toBe([])->and($e->abstained)->toBe([]);
});

it('settles the boons by vote: more than half decides, a ghost votes too, and the one voting alone decides at once', function () {
    $solo = new SiegeEngine(3, 'warden', UnitRegistry::default(), SiegeRules::default());
    $solo->offer = ['sharpened-bolts', 'long-barrels', 'quick-loaders'];
    $solo->act(1, ['type' => 'pick_boon', 'boon' => 'long-barrels']);
    expect($solo->offer)->toBeNull()->and($solo->boons)->toBe(['long-barrels']);

    $e = lapseEngine(5, [3]);
    $e->wave = 2;
    foreach ([1, 2, 4] as $by) {
        $e->act($by, ['type' => 'vote', 'seat' => 3]);
    }
    sendWave($e);   // seat 3 is a ghost now
    $e->offer = ['sharpened-bolts', 'long-barrels', 'quick-loaders'];
    $e->boonVotes = [];
    expect($e->boonVoters())->toBe([1, 2, 3, 4, 5]);
    $e->act(1, ['type' => 'pick_boon', 'boon' => 'quick-loaders']);
    $e->act(2, ['type' => 'pick_boon', 'boon' => 'quick-loaders']);
    expect($e->offer)->not->toBeNull()->and($e->boonVotes)->toBe([1 => 'quick-loaders', 2 => 'quick-loaders']);
    expect(fn () => $e->act(1, ['type' => 'start_wave']))->toThrow(RuleViolation::class, 'Choose a boon');
    $e->act(3, ['type' => 'pick_boon', 'boon' => 'sharpened-bolts']);   // the ghost has a vote
    expect($e->offer)->not->toBeNull();
    $e->act(4, ['type' => 'pick_boon', 'boon' => 'quick-loaders']);   // three of five
    expect($e->offer)->toBeNull()->and($e->boons)->toBe(['quick-loaders'])->and($e->boonVotes)->toBe([]);
});

it('lets only the one who built a structure or barricade sell it, at a table of several', function () {
    $e = lapseEngine(4, [3]);
    $e->gold = 100;
    $e->seatData[2]['gold'] = 100;
    $e->act(1, ['type' => 'build', 'kind' => 'tower', 'hex' => '2,1']);
    $e->act(1, ['type' => 'build_wall', 'hex' => '2,0', 'to' => '3,0']);
    foreach ([['sell', ['hex' => '2,1']], ['sell_wall', ['hex' => '2,0', 'to' => '3,0']]] as [$type, $extra]) {
        expect(fn () => $e->act(3, ['type' => $type, ...$extra]))->toThrow(RuleViolation::class, 'Only the one who built it');
    }
    // anyone may still upgrade or mend what is there
    $e->seatData[2]['gold'] = 100;
    $e->act(2, ['type' => 'upgrade', 'hex' => '2,1']);
    expect($e->structures['2,1']['owner'])->toBe(1)->and($e->structures['2,1']['level'])->toBe(2);
    $e->act(2, ['type' => 'upgrade_wall', 'hex' => '2,0', 'to' => '3,0']);
    expect($e->barricades[Board::edgeKey(Hex::fromKey('2,0'), Hex::fromKey('3,0'))]['owner'] ?? null)->toBe(1);
    $e->act(1, ['type' => 'sell', 'hex' => '2,1']);
    expect($e->structures)->not->toHaveKey('2,1');
});

it('keeps the damage each defender dealt, by kind of shooter, for the result', function () {
    $e = lapseEngine(3, []);
    $e->gold = 200;
    $e->seatData[2]['gold'] = 200;
    $e->act(1, ['type' => 'place', 'hex' => '3,0']);
    $e->act(2, ['type' => 'build', 'kind' => 'tower', 'hex' => '2,2']);
    sendWave($e);
    expect(array_keys($e->creditBy))->each->toBeIn([1, 2, 3]);
    expect(array_sum(array_map('array_sum', $e->creditBy)))->toBe(array_sum($e->credit));
    $again = SiegeEngine::fromArray($e->toArray(), UnitRegistry::default());
    expect($again->creditBy)->toBe($e->creditBy)->and($again->left)->toBe($e->left)->and($again->abstained)->toBe($e->abstained);
});

it('sends a fresh map when the host begins and the board grows, even though the page had the lobby\'s', function () {
    $users = collect(['Ada', 'Bo', 'Cy', 'Di', 'Ed'])->map(fn (string $n) => User::factory()->create(['name' => $n]));
    $this->actingAs($users[0])->post(route('siege.lapse'), ['champion' => 'warden']);
    $game = Game::query()->latest('id')->firstOrFail();
    foreach ($users->slice(1) as $i => $u) {
        auth()->logout();
        $this->app['auth']->forgetGuards();
        $this->actingAs($u)->post(route('siege.join.store', $game), ['name' => $u->name, 'champion' => 'marksman']);
    }
    $lobby = $this->actingAs($users[1])->get(route('siege.show', $game))->viewData('page')['props'];
    $before = $lobby['board']['radius'];
    expect($lobby['siege']['map_radius'])->toBe($before);

    $this->actingAs($users[0])->post(route('siege.actions', $game), ['type' => 'begin'])->assertSessionHasNoErrors();

    $version = app(HandleInertiaRequests::class)->version(request());
    $reload = $this->actingAs($users[1])->get(route('siege.show', $game), [
        'X-Inertia' => 'true', 'X-Inertia-Version' => (string) $version, 'X-Inertia-Partial-Component' => 'Siege/Play',
        'X-Inertia-Partial-Data' => 'siege', 'X-Inertia-Except-Once-Props' => "siege-board-{$before},catalogue",
    ])->assertOk()->json('props');
    $after = $reload['siege']['map_radius'];
    expect($after)->toBeGreaterThan($before);   // five defenders: a bigger board than the lobby's
    // the page sees the radius moved on, and asks for the map: it is sent again, at the new size, though the page held the old one
    $map = $this->actingAs($users[1])->get(route('siege.show', $game), [
        'X-Inertia' => 'true', 'X-Inertia-Version' => (string) $version, 'X-Inertia-Partial-Component' => 'Siege/Play',
        'X-Inertia-Partial-Data' => 'board', 'X-Inertia-Except-Once-Props' => "siege-board-{$before},catalogue",
    ])->assertOk()->json('props');
    expect($map['board']['radius'])->toBe($after)->and(count($map['board']['tiles']))->toBeGreaterThan(count($lobby['board']['tiles']));
});
