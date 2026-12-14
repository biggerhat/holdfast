<?php

use App\Game\Engine\RuleViolation;
use App\Game\Expedition\ExpeditionBot;
use App\Game\Expedition\ExpeditionEngine;
use App\Game\Expedition\ExpeditionMap;
use App\Game\Gauntlet\UnitRegistry;
use App\Game\Skirmish\SkirmishEngine;
use App\Models\Game;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

function expedition(int $seed = 5, string $champion = 'warden'): ExpeditionEngine
{
    return new ExpeditionEngine($seed, $champion, app(UnitRegistry::class));
}

/** Win the fight under way: every enemy but one falls, and the champion strikes the last, which has 1 Health and stands beside it. */
function winFight(ExpeditionEngine $e): void
{
    $f = SkirmishEngine::fromArray($e->fight);
    $left = null;
    foreach ($f->pieces as $i => $p) {
        if ($p['seat'] === 2) {
            if ($left === null) {
                $left = $i;
                $f->pieces[$i]['hp'] = 1;
                $f->pieces[$i]['hex'] = '0,1';
            } else {
                $f->pieces[$i]['hex'] = null;
                $f->pieces[$i]['hp'] = 0;
            }
        }
    }
    $f->pieces[0]['hex'] = '0,2';
    $e->fight = [...$f->toArray(), 'kind' => $e->fight['kind']];
    $e->act(1, ['type' => 'attack', 'piece' => 0, 'target' => '0,1']);
}

it('draws a map that climbs from fights to a rest and the boss, the same for the same seed', function () {
    $rules = expedition()->rules();
    foreach ([1, 2, 3, 99, 12345] as $seed) {
        $m = ExpeditionMap::generate($seed, $rules);
        expect($m)->toBe(ExpeditionMap::generate($seed, $rules));
        $floors = (int) $rules['floors'];
        $boss = end($m['nodes']);
        expect($boss['kind'])->toBe('boss')->and($boss['row'])->toBe($floors);
        foreach ($m['nodes'] as $n) {
            if ($n['row'] === 0) {
                expect($n['kind'])->toBe('fight');
            }
            if ($n['row'] === $floors - 1) {
                expect($n['kind'])->toBe('rest');
            }
            if ($n['row'] < (int) $rules['elite_from']) {
                expect($n['kind'])->not->toBe('elite');
            }
            // every place but the boss leads up, and every place above the first row is reached from below
            if ($n['kind'] !== 'boss') {
                expect(collect($m['edges'])->contains(fn ($e) => $e[0] === $n['id']))->toBeTrue();
            }
            if ($n['row'] > 0) {
                expect(collect($m['edges'])->contains(fn ($e) => $e[1] === $n['id']))->toBeTrue();
            }
        }
        foreach ($m['edges'] as [$a, $b]) {
            expect($m['nodes'][$b]['row'])->toBe($m['nodes'][$a]['row'] + 1);
        }
    }
});

it('sets out with the Champion and two recruits, and only goes where the road leads', function () {
    $e = expedition();
    expect($e->party)->toHaveCount(3)->and($e->party[0]['kind'])->toBe('champion')->and($e->party[1]['kind'])->toBe('unit');
    $above = collect($e->map['nodes'])->first(fn ($n) => $n['row'] === 1)['id'];
    expect(fn () => $e->act(1, ['type' => 'go', 'node' => $above]))->toThrow(RuleViolation::class);
    expect(fn () => $e->act(2, ['type' => 'end_turn']))->toThrow(RuleViolation::class);
    $e->act(1, ['type' => 'go', 'node' => $e->next()[0]]);
    expect($e->phase)->toBe('fight')->and($e->floor())->toBe(1);
    $f = SkirmishEngine::fromArray($e->fight);
    expect(collect($f->pieces)->where('seat', 1))->toHaveCount(3)
        ->and(collect($f->pieces)->where('seat', 2)->count())->toBeGreaterThanOrEqual(2)
        ->and($f->overload)->toBeFalse();
});

it('pays out after a won fight, patches the party up and offers spoils', function () {
    $e = expedition();
    $e->act(1, ['type' => 'go', 'node' => $e->next()[0]]);
    $gold = $e->gold;
    winFight($e);
    expect($e->phase)->toBe('reward')
        ->and($e->gold)->toBe($gold + $e->rules()['gold']['fight'])
        ->and(collect($e->offer)->pluck('type')->all())->toContain('recruit', 'relic', 'heal');
    $recruit = collect($e->offer)->search(fn ($o) => $o['type'] === 'recruit');
    $e->act(1, ['type' => 'pick', 'index' => $recruit]);
    expect($e->party)->toHaveCount(4)->and($e->phase)->toBe('map');
});

it('refuses a recruit when the party is full, and a buy that costs too much', function () {
    $e = expedition();
    $unit = array_key_first(app(UnitRegistry::class)->units());
    $e->phase = 'reward';
    $e->offer = [['type' => 'recruit', 'unit' => $unit]];
    $e->act(1, ['type' => 'pick', 'index' => 0]);   // 4 of 4
    $e->phase = 'reward';
    $e->offer = [['type' => 'recruit', 'unit' => $unit]];
    expect(fn () => $e->act(1, ['type' => 'pick', 'index' => 0]))->toThrow(RuleViolation::class, 'full');

    $e->phase = 'shop';
    $e->gold = 10;
    $e->offer = [['type' => 'relic', 'relic' => 'whetstone', 'price' => 40], ['type' => 'heal', 'pct' => 50, 'price' => 10]];
    expect(fn () => $e->act(1, ['type' => 'buy', 'index' => 0]))->toThrow(RuleViolation::class, '40 gold');
    $e->party[0]['hp'] = 1;
    $e->act(1, ['type' => 'buy', 'index' => 1]);
    expect($e->gold)->toBe(0)->and($e->party[0]['hp'])->toBeGreaterThan(1)->and($e->offer)->toHaveCount(1)->and($e->phase)->toBe('shop');
    $e->act(1, ['type' => 'leave']);
    expect($e->phase)->toBe('map');
});

it('lets relics change the party: attack in the fight, Health at once', function () {
    $e = expedition();
    $hp = $e->party[1]['max'];
    $e->phase = 'reward';
    $e->offer = [['type' => 'relic', 'relic' => 'plating']];
    $e->act(1, ['type' => 'pick', 'index' => 0]);
    expect($e->party[1]['max'])->toBe($hp + 3);
    $e->relics[] = 'whetstone';
    $e->act(1, ['type' => 'go', 'node' => $e->next()[0]]);
    $f = SkirmishEngine::fromArray($e->fight);
    expect($f->stats($f->pieces[0])['attack'])->toBe($e->party[0]['stats']['attack'] + 1);
});

it('rests, and answers events within what it can afford', function () {
    $e = expedition();
    $e->party[0]['hp'] = 2;
    $e->phase = 'rest';
    $e->act(1, ['type' => 'rest']);
    expect($e->party[0]['hp'])->toBeGreaterThan(2)->and($e->phase)->toBe('map');

    $e->phase = 'event';
    $e->event = 'shrine';
    $e->gold = 5;
    expect(fn () => $e->act(1, ['type' => 'choose', 'index' => 0]))->toThrow(RuleViolation::class, 'afford');
    $e->gold = 15;
    $e->party[0]['hp'] = 2;
    $e->act(1, ['type' => 'choose', 'index' => 0]);
    expect($e->gold)->toBe(0)->and($e->party[0]['hp'])->toBeGreaterThan(2)->and($e->phase)->toBe('map');
});

it('ends when the whole party falls, with no winner', function () {
    $e = expedition();
    $e->act(1, ['type' => 'go', 'node' => $e->next()[0]]);
    $f = SkirmishEngine::fromArray($e->fight);
    foreach ($f->pieces as $i => $p) {
        if ($p['seat'] === 1 && $i > 0) {
            $f->pieces[$i]['hex'] = null;
            $f->pieces[$i]['hp'] = 0;
        }
    }
    $f->pieces[0]['hp'] = 1;
    $e->fight = [...$f->toArray(), 'kind' => 'fight'];
    // keep passing: the enemy finishes the Champion
    for ($i = 0; $i < 40 && ! $e->isFinished(); $i++) {
        $e->act(1, ['type' => 'end_turn']);
    }
    expect($e->isFinished())->toBeTrue()->and($e->won)->toBeFalse()->and($e->winnerSeat())->toBeNull();
    expect(fn () => $e->act(1, ['type' => 'end_turn']))->toThrow(RuleViolation::class);
});

it('counts a fight as won when the enemy still stands at the round limit', function () {
    $f = SkirmishEngine::withPieces([
        ['seat' => 1, 'id' => 'warden', 'hp' => 5, 'max' => 5, 'hex' => '-3,4'],
        ['seat' => 2, 'id' => 'warden', 'hp' => 5, 'max' => 5, 'hex' => '3,-4'],
    ], null, 2, overload: false);
    $f->timeWinner = 1;
    for ($i = 0; $i < 10 && ! $f->isFinished(); $i++) {
        $f->act($f->active, ['type' => 'end_turn']);
    }
    expect($f->isFinished())->toBeTrue()->and($f->winnerSeat())->toBe(1);
});

it('saves and loads mid-run without losing anything', function () {
    $e = expedition(9, 'marksman');
    $bot = new ExpeditionBot;
    for ($i = 0; $i < 25; $i++) {
        $bot->step($e);
    }
    $again = ExpeditionEngine::fromArray(json_decode(json_encode($e->toArray()), true), app(UnitRegistry::class));
    expect($again->toArray())->toEqual($e->toArray());
});

it('plays a whole run with the bot without getting stuck', function () {
    foreach ([[3, 'revenant']] as [$seed, $champion]) {
        $e = expedition($seed, $champion);
        $bot = new ExpeditionBot;
        for ($i = 0; $i < 3000 && ! $e->isFinished(); $i++) {
            $bot->step($e);
        }
        expect($e->isFinished())->toBeTrue()->and($e->floor())->toBeGreaterThanOrEqual(1);
    }
});

it('starts, shows and plays an Expedition over HTTP, for its owner only', function () {
    $user = User::factory()->create();
    $this->get(route('expedition.index'))->assertOk()->assertInertia(fn (Assert $p) => $p->component('Expedition/Index')->has('champions', 8));
    $this->actingAs($user)->post(route('expedition.start'), ['champion' => 'nobody'])->assertSessionHasErrors('champion');
    $this->actingAs($user)->post(route('expedition.start'), ['champion' => 'shade'])->assertRedirect();
    $game = Game::query()->where('game_type', Game::TYPE_EXPEDITION)->latest('id')->firstOrFail();
    expect($game->status)->toBe(Game::ACTIVE);
    $this->actingAs($user)->get(route('expedition.show', $game))->assertInertia(fn (Assert $p) => $p
        ->component('Expedition/Play')
        ->where('expedition.mine', true)
        ->where('expedition.phase', 'map')
        ->where('expedition.champion.name', 'Shade')
        ->has('expedition.party', 3)
        ->where('expedition.map.next', fn ($next) => count($next) >= 3));
    $node = $game->state['map']['nodes'][0]['id'];
    $this->actingAs($user)->post(route('expedition.actions', $game), ['type' => 'go', 'node' => $node])->assertSessionHasNoErrors();
    $this->actingAs($user)->get(route('expedition.show', $game))->assertInertia(fn (Assert $p) => $p
        ->where('expedition.phase', 'fight')
        ->where('expedition.fight.pieces.0.options.cannot', null)
        ->where('expedition.fight.pieces.1.kind', 'unit'));
    $this->actingAs($user)->post(route('expedition.actions', $game), ['type' => 'rest'])->assertSessionHasErrors('action');
    $this->actingAs($user)->post(route('expedition.actions', $game), ['type' => 'end_turn'])->assertSessionHasNoErrors();

    // someone else may watch, not play
    $other = User::factory()->create();
    $this->actingAs($other)->get(route('expedition.show', $game))->assertInertia(fn (Assert $p) => $p->where('expedition.mine', false)->where('expedition.map.next', []));
    $this->actingAs($other)->post(route('expedition.actions', $game), ['type' => 'end_turn'])->assertForbidden();
    $this->actingAs($user)->get(route('expedition.index'))->assertInertia(fn (Assert $p) => $p->has('mine', 1));
});

it('keeps Expeditions out of Holdfast lists', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->post(route('expedition.start'), ['champion' => 'graviton']);
    $this->actingAs($user)->get(route('skirmish.index'))->assertInertia(fn (Assert $p) => $p->has('mine', 0));
});
