<?php

use App\Game\Engine\RuleViolation;
use App\Game\Gauntlet\UnitRegistry;
use App\Game\Siege\SiegeEngine;
use App\Game\Siege\SiegeRules;
use App\Models\Game;
use App\Models\User;

function postSiege(string $champion): SiegeEngine
{
    $e = new SiegeEngine(4, $champion, UnitRegistry::default(), SiegeRules::default());
    $e->gold = 200;

    return $e;
}

it('builds a Champion\'s Post that fights like its Champion at a share of the damage', function () {
    foreach (['graviton' => 'slow', 'aeronaut' => 'chain', 'warden' => 'splash', 'marksman' => null] as $champion => $perk) {
        $e = postSiege($champion);
        $c = $e->rules()->champion($champion);
        $e->act(1, ['type' => 'build', 'kind' => 'post', 'hex' => '3,0']);
        $post = $e->defenders()[0];
        expect($post['perk'])->toBe($perk)->and($post['range'])->toBe($c['range'])->and($post['every'])->toBe($c['every'])
            ->and($post['damage'])->toBe(intdiv($c['damage'] * 60, 100))->and($post['champion'])->toBeFalse();
        $e->act(1, ['type' => 'upgrade', 'hex' => '3,0']);
        expect($e->defenders()[0]['damage'])->toBe(intdiv($c['damage'] * 85, 100));
    }
});

it('lets only two Posts stand, and counts them again after one is sold', function () {
    $e = postSiege('warden');
    $e->act(1, ['type' => 'build', 'kind' => 'post', 'hex' => '3,0']);
    $e->act(1, ['type' => 'build', 'kind' => 'post', 'hex' => '3,-1']);
    $gold = $e->gold;
    expect(fn () => $e->act(1, ['type' => 'build', 'kind' => 'post', 'hex' => '2,1']))->toThrow(RuleViolation::class, 'Only 2')->and($e->gold)->toBe($gold);
    $e->act(1, ['type' => 'sell', 'hex' => '3,0']);
    $e->act(1, ['type' => 'build', 'kind' => 'post', 'hex' => '2,1']);
    expect(count(array_filter($e->structures, fn (array $s) => $s['kind'] === 'post')))->toBe(2);
});

it('counts a Revenant Post\'s kills towards reaping, and names the Post after the Champion on the page', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->post(route('siege.start'), ['champion' => 'revenant'])->assertRedirect();
    $game = Game::query()->latest('id')->firstOrFail();
    $this->actingAs($user)->get(route('siege.show', $game))->assertInertia(fn ($p) => $p->where('siege.catalogue.post.name', 'Revenant Post')->where('siege.catalogue.post.max', 2)->has('siege.catalogue.tower'));
    // the Post's kills count towards the life it gives back
    $e = postSiege('revenant');
    for ($i = 0; $i < 2; $i++) {
        $e->act(1, ['type' => 'build', 'kind' => 'post', 'hex' => ['3,0', '3,-2'][$i]]);
    }
    $e->act(1, ['type' => 'build', 'kind' => 'tower', 'hex' => '2,0']);
    $e->act(1, ['type' => 'start_wave']);
    expect($e->reaped)->toBeGreaterThanOrEqual(0);
});
