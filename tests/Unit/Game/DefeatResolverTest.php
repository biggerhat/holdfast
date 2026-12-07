<?php

use App\Game\Board\Board;
use App\Game\Hex\Hex;
use App\Game\Hex\HexGrid;
use App\Game\Rules\DefeatResolver;
use App\Game\Rules\RuleSet;

function resolver(string $mode): DefeatResolver
{
    return new DefeatResolver(RuleSet::default(['defeat' => $mode]));
}

function owned(int $player, array $keys): Board
{
    $b = new Board(HexGrid::hexagon(3));
    foreach ($keys as $k) {
        $b->claim(Hex::fromKey($k), $player);
    }

    return $b;
}

it('gives the killer the tile the Champion fell on, and respawns them', function () {
    $b = owned(1, ['0,0', '1,0', '2,0']);
    $o = resolver('respawn_or_eliminate')->resolve($b, victim: 1, fellOn: new Hex(1, 0), killer: 2);
    expect($b->ownerOf(new Hex(1, 0)))->toBe(2)
        ->and($o->eliminated)->toBeFalse()->and($o->respawnsNextTurn)->toBeTrue()
        ->and($o->tileNowOwnedBy)->toBe(2)->and($o->killerRewarded)->toBeTrue()
        ->and($b->countOwnedBy(1))->toBe(2);
});

it('leaves the tile neutral when nobody killed the Champion', function () {
    $b = owned(1, ['0,0', '1,0']);
    $o = resolver('respawn_or_eliminate')->resolve($b, 1, new Hex(1, 0), killer: null);
    expect($b->ownerOf(new Hex(1, 0)))->toBeNull()->and($o->tileNowOwnedBy)->toBeNull();
});

it('eliminates a player defeated while owning no tiles', function () {
    $b = owned(2, ['3,0']); // victim 1 owns nothing, standing on a neutral tile
    $o = resolver('respawn_or_eliminate')->resolve($b, 1, new Hex(0, 0), killer: 2);
    expect($o->eliminated)->toBeTrue()->and($o->respawnsNextTurn)->toBeFalse();
});

it('eliminates when the fatal blow costs the last owned tile', function () {
    $b = owned(1, ['1,0']);
    $o = resolver('respawn_or_eliminate')->resolve($b, 1, new Hex(1, 0), killer: 2);
    expect($o->eliminated)->toBeTrue();
});

it('eliminates immediately in permanent mode and never in respawn mode', function () {
    $many = fn () => owned(1, ['0,0', '1,0', '2,0']);
    expect(resolver('permanent')->resolve($many(), 1, new Hex(1, 0), 2)->eliminated)->toBeTrue()
        ->and(resolver('respawn')->resolve(owned(2, []), 1, new Hex(0, 0), 2)->eliminated)->toBeFalse();
});

it('pays no kill reward for self or environmental defeats', function () {
    expect(resolver('respawn')->resolve(owned(1, ['0,0']), 1, new Hex(0, 0), killer: null)->killerRewarded)->toBeFalse()
        ->and(resolver('respawn')->resolve(owned(1, ['0,0']), 1, new Hex(0, 0), killer: 1, killerTakesTile: true)->killerRewarded)->toBeFalse();
});

it('offers owned, unoccupied tiles to respawn on', function () {
    $b = owned(1, ['0,0', '1,0', '2,0']);
    $opts = resolver('respawn_or_eliminate')->respawnOptions($b, 1, new Hex(-3, 0), occupied: [new Hex(1, 0)]);
    expect(array_map(fn ($h) => $h->key(), $opts))->toEqualCanonicalizing(['0,0', '2,0']);
});

it('falls back to the start hex only in plain respawn mode', function () {
    $b = owned(2, []);
    expect(resolver('respawn')->respawnOptions($b, 1, new Hex(-3, 0)))->toHaveCount(1)
        ->and(resolver('respawn_or_eliminate')->respawnOptions($b, 1, new Hex(-3, 0)))->toBe([]);
});
