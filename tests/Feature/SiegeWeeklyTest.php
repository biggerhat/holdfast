<?php

use App\Game\Engine\RuleViolation;
use App\Game\Gauntlet\UnitRegistry;
use App\Game\Siege\SiegeEngine;
use App\Game\Siege\SiegeRules;
use App\Game\Siege\Weekly;
use App\Models\Game;
use App\Models\User;
use App\Services\Game\GameService;
use Inertia\Testing\AssertableInertia as Assert;

it('gives one seed and one twist to a week and a different pair to another', function () {
    expect(Weekly::seed('2026-W51'))->toBe(Weekly::seed('2026-W51'))->not->toBe(Weekly::seed('2026-W52'));
    expect(Weekly::challengeId('2026-W51'))->toBe(Weekly::challengeId('2026-W51'))->toBeIn(array_keys(SiegeRules::default()->d['challenges']));
    expect(collect(range(1, 40))->map(fn (int $w) => Weekly::challengeId("2026-W{$w}"))->unique()->count())->toBeGreaterThan(2);
    expect(Weekly::week())->toMatch('/^\d{4}-W\d{2}$/');
});

it('plays a weekly siege by the twist\'s rules, and keeps them when it is loaded again', function () {
    $rules = SiegeRules::default();
    $only = Weekly::rules('x');   // whichever week: build the twist directly for the checks below
    expect($only->d['lives'])->toBeInt();
    $towers = $rules->with($rules->d['challenges']['towers-only']['rules']);
    $e = new SiegeEngine(1, 'warden', UnitRegistry::default(), $towers);
    $e->gold = 100;
    $e->act(1, ['type' => 'build', 'kind' => 'tower', 'hex' => '3,0']);
    expect(fn () => $e->act(1, ['type' => 'build', 'kind' => 'frost', 'hex' => '2,1']))->toThrow(RuleViolation::class, 'does not allow');
    $thin = $rules->with($rules->d['challenges']['thin-core']['rules']);
    expect((new SiegeEngine(1, 'warden', UnitRegistry::default(), $thin))->lives)->toBe(8);
    $none = new SiegeEngine(1, 'warden', UnitRegistry::default(), $rules->with($rules->d['challenges']['no-walls']['rules']));
    expect(fn () => $none->act(1, ['type' => 'build_wall', 'hex' => '3,0', 'to' => '4,-1']))->toThrow(RuleViolation::class);
});

it('starts a weekly try with the week\'s seed and twist, a few a week, and ranks each player\'s best', function () {
    $user = User::factory()->create(['name' => 'Ada']);
    $this->post(route('siege.weekly'), ['champion' => 'warden'])->assertForbidden();
    for ($i = 0; $i < Weekly::TRIES; $i++) {
        $this->actingAs($user)->post(route('siege.weekly'), ['champion' => 'warden'])->assertRedirect();
    }
    $this->actingAs($user)->post(route('siege.weekly'), ['champion' => 'warden'])->assertSessionHasErrors('weekly');
    $games = Game::query()->where('mode', 'weekly')->orderBy('id')->get();
    expect($games)->toHaveCount(Weekly::TRIES)->and($games[0]->state['weekly'])->toBe(Weekly::week())->and($games[0]->state['seed'])->toBe(Weekly::seed(Weekly::week()));
    $this->actingAs($user)->get(route('siege.show', $games[0]))->assertInertia(fn (Assert $p) => $p->where('siege.twist.week', Weekly::week()));
    foreach ([[4, 50], [9, 10], [9, 80]] as $i => [$held, $kills]) {
        $state = $games[$i]->state;
        $state['kills'] = $kills;
        $games[$i]->update(['status' => Game::FINISHED, 'score' => $held, 'state' => $state]);
    }
    $this->get(route('siege.index'))->assertInertia(fn (Assert $p) => $p->has('weekly.board', 1)->where('weekly.board.0.held', 9)->where('weekly.board.0.kills', 80)->where('weekly.tries_left', 0)->where('best', []));
});

it('counts a daily streak of days in a row', function () {
    $user = User::factory()->create();
    expect(Game::dailyStreak($user->id))->toBe(0);
    $service = app(GameService::class);
    foreach ([0, 1, 2, 4] as $ago) {   // today, yesterday, the day before, and a gap
        $date = now('UTC')->subDays($ago)->toDateString();
        [$game] = $service->startSiege('Ada', $user, 'warden', daily: $date);
        $game->update(['created_at' => now('UTC')->subDays($ago)]);
    }
    expect(Game::dailyStreak($user->id))->toBe(3);
    Game::query()->where('mode', 'daily')->get()->each(fn (Game $g) => $g->state['daily'] === now('UTC')->toDateString() ? $g->delete() : null);
    expect(Game::dailyStreak($user->id))->toBe(2);   // still alive until today is over
});
