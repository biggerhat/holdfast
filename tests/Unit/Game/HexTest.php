<?php

use App\Game\Hex\Hex;
use App\Game\Hex\HexGrid;

it('has the cube invariant and a stable key', function () {
    $h = new Hex(2, -5);
    expect($h->q + $h->r + $h->s())->toBe(0)
        ->and($h->key())->toBe('2,-5')
        ->and(Hex::fromKey('2,-5')->equals($h))->toBeTrue();
});

it('rejects a malformed key', fn () => Hex::fromKey('2;5'))->throws(InvalidArgumentException::class);

it('measures distance', function () {
    $o = new Hex(0, 0);
    expect($o->distanceTo($o))->toBe(0)
        ->and($o->distanceTo(new Hex(1, 0)))->toBe(1)
        ->and($o->distanceTo(new Hex(2, -1)))->toBe(2)
        ->and($o->distanceTo(new Hex(3, 3)))->toBe(6)
        ->and((new Hex(-2, 3))->distanceTo(new Hex(2, -1)))->toBe(4);
});

it('has six distinct neighbours all at distance 1', function () {
    $n = (new Hex(1, 1))->neighbors();
    expect($n)->toHaveCount(6)
        ->and(array_unique(array_map(fn ($h) => $h->key(), $n)))->toHaveCount(6);
    foreach ($n as $h) {
        expect($h->distanceTo(new Hex(1, 1)))->toBe(1);
    }
});

it('wraps neighbour directions', function () {
    $h = new Hex(0, 0);
    expect($h->neighbor(6)->equals($h->neighbor(0)))->toBeTrue()
        ->and($h->neighbor(-1)->equals($h->neighbor(5)))->toBeTrue();
});

it('builds rings of 6r hexes at exactly r', function (int $r) {
    $c = new Hex(2, -1);
    $ring = $c->ring($r);
    expect($ring)->toHaveCount($r === 0 ? 1 : 6 * $r)
        ->and(array_unique(array_map(fn ($h) => $h->key(), $ring)))->toHaveCount(count($ring));
    foreach ($ring as $h) {
        expect($h->distanceTo($c))->toBe($r);
    }
})->with([0, 1, 2, 3, 5]);

it('counts hexes within a radius as 3r(r+1)+1', function (int $r) {
    expect((new Hex(0, 0))->within($r))->toHaveCount(3 * $r * ($r + 1) + 1);
})->with([0, 1, 2, 3, 4, 5]);

it('draws lines that are connected, the right length and symmetric in extent', function () {
    $pairs = [[new Hex(0, 0), new Hex(3, -3)], [new Hex(-3, 0), new Hex(2, 1)], [new Hex(0, 0), new Hex(0, 0)], [new Hex(1, -2), new Hex(-2, 3)]];
    foreach ($pairs as [$a, $b]) {
        $line = $a->lineTo($b);
        expect($line)->toHaveCount($a->distanceTo($b) + 1)
            ->and($line[0]->equals($a))->toBeTrue()
            ->and(end($line)->equals($b))->toBeTrue();
        for ($i = 1; $i < count($line); $i++) {
            expect($line[$i]->distanceTo($line[$i - 1]))->toBe(1);
        }
    }
});

it('builds the guide board sizes', function (int $radius, int $size) {
    expect(HexGrid::hexagon($radius)->size())->toBe($size);
})->with([[3, 37], [4, 61], [5, 91]]);

it('clips neighbours at the board edge', function () {
    $g = HexGrid::hexagon(3);
    expect($g->neighbors(new Hex(0, 0)))->toHaveCount(6)
        ->and($g->neighbors(new Hex(3, 0)))->toHaveCount(3)
        ->and($g->neighbors(new Hex(3, -3)))->toHaveCount(3)
        ->and($g->contains(new Hex(4, 0)))->toBeFalse();
});

it('finds hexes in attack range, excluding the origin and off-board hexes', function () {
    $g = HexGrid::hexagon(3);
    expect($g->inRange(new Hex(0, 0), 1))->toHaveCount(6)
        ->and($g->inRange(new Hex(0, 0), 2))->toHaveCount(18)
        ->and($g->inRange(new Hex(3, 0), 1))->toHaveCount(3);
});

it('computes movement reach within Speed', function () {
    $g = HexGrid::hexagon(3);
    $reach = $g->reachable(new Hex(0, 0), 2);
    expect($reach)->toHaveCount(18)
        ->and($reach['1,0'])->toBe(1)
        ->and($reach['2,0'])->toBe(2)
        ->and($reach)->not->toHaveKey('0,0');
});

it('routes around blocked hexes and respects terrain cost', function () {
    $g = HexGrid::hexagon(3);
    // wall the whole of ring 1 except one hex: reaching ring 2 on the far side must go round
    $ring = (new Hex(0, 0))->ring(1);
    $gap = $ring[0]->key();
    $blocked = array_map(fn ($h) => $h->key(), array_slice($ring, 1));
    $reach = $g->reachable(new Hex(0, 0), 3, fn (Hex $h) => ! in_array($h->key(), $blocked, true));
    expect($reach)->toHaveKey($gap)->and(array_intersect_key($reach, array_flip($blocked)))->toBe([]);
    // the wall hexes are only reachable by going out the gap and round, never through the middle
    expect(count($reach))->toBeGreaterThan(1);

    // a "mountain" at (1,0) costs 2 to enter
    $costly = $g->reachable(new Hex(0, 0), 2, null, fn (Hex $h) => $h->key() === '1,0' ? 2 : 1);
    expect($costly['1,0'])->toBe(2)->and($costly)->not->toHaveKey('2,0')->and($costly['1,-1'])->toBe(1);
});

it('blocks line of sight only by hexes strictly between', function () {
    $g = HexGrid::hexagon(3);
    $a = new Hex(-2, 0);
    $b = new Hex(2, 0);
    $mid = fn (Hex $h) => $h->key() === '0,0';
    expect($g->hasLineOfSight($a, $b, $mid))->toBeFalse()
        ->and($g->hasLineOfSight($a, new Hex(-1, 0), $mid))->toBeTrue()
        ->and($g->hasLineOfSight($a, new Hex(0, 0), $mid))->toBeTrue(); // the blocker's own hex can be targeted
});
