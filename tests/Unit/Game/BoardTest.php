<?php

use App\Game\Board\Board;
use App\Game\Hex\Hex;
use App\Game\Hex\HexGrid;

function board(array $unclaimable = []): Board
{
    return new Board(HexGrid::hexagon(3), $unclaimable);
}

it('starts neutral and tracks ownership separately from anything standing there', function () {
    $b = board();
    expect($b->ownerOf(new Hex(0, 0)))->toBeNull();
    $b->claim(new Hex(0, 0), 1);
    expect($b->ownerOf(new Hex(0, 0)))->toBe(1)->and($b->countOwnedBy(1))->toBe(1);
});

it('lets a claim take a tile from another player', function () {
    $b = board();
    $b->claim(new Hex(1, 0), 1);
    $b->claim(new Hex(1, 0), 2);
    expect($b->ownerOf(new Hex(1, 0)))->toBe(2)->and($b->countOwnedBy(1))->toBe(0);
});

it('can set a tile back to neutral', function () {
    $b = board();
    $b->claim(new Hex(1, 0), 1);
    $b->neutralize(new Hex(1, 0));
    expect($b->ownerOf(new Hex(1, 0)))->toBeNull();
});

it('flips only tiles another player owns', function () {
    $b = board();
    $b->claim(new Hex(1, 0), 2);
    expect($b->flip(new Hex(1, 0), 1))->toBeTrue()->and($b->ownerOf(new Hex(1, 0)))->toBe(1)
        ->and($b->flip(new Hex(1, 0), 1))->toBeFalse()   // already mine
        ->and($b->flip(new Hex(0, 1), 1))->toBeFalse();  // neutral
});

it('refuses to claim unclaimable tiles and excludes them from the win total', function () {
    $b = board([new Hex(0, 0)]);
    expect($b->claim(new Hex(0, 0), 1))->toBeFalse()->and($b->ownerOf(new Hex(0, 0)))->toBeNull()
        ->and($b->claimableCount())->toBe(36);
});

it('applies effects to adjacent tiles and reports only what changed', function () {
    $b = board();
    $b->claim(new Hex(1, 0), 2);
    $b->claim(new Hex(-1, 0), 1);
    expect($b->applyToAdjacent(new Hex(0, 0), 'flip', 1))->toHaveCount(1) // only the enemy tile
        ->and($b->ownerOf(new Hex(1, 0)))->toBe(1);
    expect($b->applyToAdjacent(new Hex(0, 0), 'claim', 3))->toHaveCount(6)
        ->and($b->applyToAdjacent(new Hex(0, 0), 'neutralize'))->toHaveCount(6)
        ->and($b->countOwnedBy(3))->toBe(0);
});

it('clips adjacent effects at the board edge', function () {
    expect(board()->applyToAdjacent(new Hex(3, 0), 'claim', 1))->toHaveCount(3);
});

it('rejects hexes off the board', fn () => board()->claim(new Hex(9, 9), 1))->throws(InvalidArgumentException::class);

it('lists and serialises ownership', function () {
    $b = board([new Hex(0, 0)]);
    $b->claim(new Hex(1, 0), 1);
    expect($b->ownedBy(1))->toHaveCount(1)
        ->and($b->toArray()['owners']['1,0'])->toBe(1)
        ->and($b->toArray()['unclaimable'])->toBe(['0,0']);
});
