<?php

use App\Game\Siege\Daily;
use App\Models\Game;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('gives the same seed and Champion for a day and a different one the next', function () {
    expect(Daily::seed('2026-12-20'))->toBe(Daily::seed('2026-12-20'))->not->toBe(Daily::seed('2026-12-21'));
    expect(Daily::champion('2026-12-20'))->toBe(Daily::champion('2026-12-20'));
});

it('starts today\'s siege once for a player and takes them back to it, with the day\'s Champion', function () {
    $user = User::factory()->create();
    $this->post(route('siege.daily'))->assertForbidden();
    $this->actingAs($user)->post(route('siege.daily'))->assertRedirect();
    $game = Game::query()->latest('id')->firstOrFail();
    expect($game->mode)->toBe('daily')->and($game->state['daily'])->toBe(Daily::today())->and($game->state['seed'])->toBe(Daily::seed(Daily::today()));
    $this->actingAs($user)->post(route('siege.daily'))->assertRedirect(route('siege.show', $game));
    expect(Game::query()->where('game_type', Game::TYPE_SIEGE)->count())->toBe(1);
    // the day survives a move, and the run stays out of the ordinary board
    $this->actingAs($user)->post(route('siege.actions', $game), ['type' => 'build', 'kind' => 'tower', 'hex' => '3,0'])->assertRedirect();
    expect($game->refresh()->state['daily'])->toBe(Daily::today());
    $this->actingAs($user)->get(route('siege.index'))->assertInertia(fn (Assert $p) => $p->where('daily.mine.uuid', $game->uuid)->where('daily.champion', fn ($n) => is_string($n))->where('best', []));
});

it('ranks the day\'s finished sieges by waves held, then enemies slain', function () {
    $day = Daily::today();
    foreach ([[10, 300], [12, 100], [12, 500]] as $i => [$held, $kills]) {
        $u = User::factory()->create(['name' => "P{$i}"]);
        $this->actingAs($u)->post(route('siege.daily'));
        $g = Game::dailySiegeOf($u->id, $day);
        $state = $g->state;
        $state['kills'] = $kills;
        $g->update(['status' => Game::FINISHED, 'score' => $held, 'state' => $state]);
    }
    $this->get(route('siege.index'))->assertInertia(fn (Assert $p) => $p->where('daily.board.0.name', 'P2')->where('daily.board.1.name', 'P1')->where('daily.board.2.name', 'P0'));
});
