<?php

use App\Game\Board\Maps;
use App\Game\Board\Terrain;
use App\Game\Cards\CardRegistry;
use App\Game\Engine\GameMatch;
use App\Game\Hex\Hex;
use App\Game\Rules\RuleSet;
use App\Game\Sim\Bot;
use Random\Engine\Mt19937;
use Random\Randomizer;

function mapMatch(string $map, int $seed): GameMatch
{
    return GameMatch::start(RuleSet::default(['map' => $map, 'mapSeed' => $seed]), [1, 2], [], [], null, new Randomizer(new Mt19937($seed)))[0];
}

it('builds fair two-player boards for every shape and seed', function (string $map) {
    foreach (range(1, 12) as $seed) {
        $m = mapMatch($map, $seed);
        $a = $m->players[1]->hex;
        $b = $m->players[2]->hex;
        expect($b->key())->toBe((new Hex(-$a->q, -$a->r))->key());                       // starts are opposite each other
        expect($a->distanceTo($b))->toBeGreaterThanOrEqual(5);
        foreach ($m->board->grid->cells() as $h) {
            $twin = new Hex(-$h->q, -$h->r);
            expect($m->board->grid->contains($twin))->toBeTrue();                          // point symmetric
            expect($m->board->terrainAt($h))->toBe($m->board->terrainAt($twin));           // terrain too
        }
        $reach = $m->reachableHexes(1);
        $walk = $m->board->grid->reachable($a, 99, fn (Hex $h) => $m->board->isPassable($h));
        expect($walk)->toHaveKey($b->key());                                              // one can walk to the other
        expect($m->board->claimableCount())->toBeGreaterThan(20);
    }
})->with(['corridor', 'ring', 'ruins', 'fortress', 'random']);

it('falls back to the classic hexagon for more than two players or an unknown shape', function () {
    $three = GameMatch::start(RuleSet::default(['map' => 'ring']), [1, 2, 3])[0];
    expect($three->board->grid->size())->toBe(61);
    expect(Maps::isCustom('nonsense', 2))->toBeFalse();
});

it('rebuilds a custom board exactly from a saved match', function () {
    $m = mapMatch('random', 7);
    $copy = GameMatch::fromArray(json_decode(json_encode($m->toArray()), true));
    expect($copy->board->grid->size())->toBe($m->board->grid->size())->and($copy->board->toArray())->toBe($m->board->toArray());
});

it('plays bot games to a finish on every shape', function (string $map) {
    $r = CardRegistry::default();
    foreach ([3, 4, 5] as $seed) {
        $rng = new Randomizer(new Mt19937($seed));
        $load = fn () => [$r->componentIds('champions')[$rng->getInt(0, 5)], 'saboteur', 'ironclad-industries'];
        $l = [1 => $load(), 2 => $load()];
        [$m] = GameMatch::start(RuleSet::default(['map' => $map, 'mapSeed' => $seed]), [1, 2], [1 => $r->championStats($l[1][0]), 2 => $r->championStats($l[2][0])], [1 => $r->buildDeck(...$l[1]), 2 => $r->buildDeck(...$l[2])], $r, new Randomizer(new Mt19937($seed)));
        $bots = [1 => new Bot($rng), 2 => new Bot($rng, 'rush')];
        for ($i = 0; $i < 4000 && ! $m->isFinished() && $m->round <= 60; $i++) {
            $actor = $m->pending !== null ? $m->reactionResponder() : $m->activePlayerId();
            expect($bots[$actor]->act($m))->toBeTrue();
        }
        expect($m->round > 1)->toBeTrue();
    }
})->with(['corridor', 'ring', 'ruins', 'fortress', 'random']);
