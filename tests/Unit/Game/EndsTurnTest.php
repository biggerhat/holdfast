<?php

use App\Game\Engine\GameMatch;
use App\Game\Hex\Hex;
use App\Game\Rules\RuleSet;

it('ends the turn once a card that says so has resolved', function () {
    $m = rtable([1 => ['garrison']]);
    $events = $m->playCard(1, 1);
    expect(rtypes($events))->toContain('turn_ended')->and($m->activePlayerId())->toBe(2);
});

it('leaves the turn alone for an ordinary card', function () {
    $m = rtable([1 => ['plan-ahead']]);
    $m->playCard(1, 1);
    expect($m->activePlayerId())->toBe(1);
});

it('waits for the reaction window before it ends the turn', function () {
    $m = rtable([1 => ['shockwave']]);
    $m->players[2]->hex = collect($m->players[1]->hex->neighbors())->first(fn (Hex $h) => $m->board->isPassable($h) && $m->championAt($h) === null);
    $m->playCard(1, 1);
    expect($m->pending)->not->toBeNull()->and($m->activePlayerId())->toBe(1);
    $events = $m->passReaction(2);
    expect(rtypes($events))->toContain('turn_ended')->and($m->activePlayerId())->toBe(2);
});

it('cannot play more cards or walk after the turn ended', function () {
    $m = rtable([1 => ['garrison', 'plan-ahead']]);
    $m->playCard(1, 1);
    expect(fn () => $m->playCard(1, 2))->toThrow(RuntimeException::class);
});

function fallTable(array $rules, int $extraTiles): GameMatch
{
    [$m] = GameMatch::start(RuleSet::default(['lateSeatTiles' => 0, 'terrain' => false, ...$rules]), [1, 2]);
    foreach (array_slice(array_values(array_filter($m->players[2]->hex->neighbors(), fn ($n) => $m->board->grid->contains($n))), 0, $extraTiles) as $n) {
        $m->board->claim($n, 2);
    }

    return $m;
}

it('keeps a Champion out for good when it cannot pay the tiles a respawn costs', function () {
    $m = fallTable(['respawnNeedsTiles' => true], 1);
    $m->dealDamage(2, 99, 1);
    expect($m->players[2]->eliminated)->toBeTrue();
    $m = fallTable(['respawnNeedsTiles' => true], 2);
    $m->dealDamage(2, 99, 1);
    expect($m->players[2]->eliminated)->toBeFalse();
});

it('puts a Champion out after its last allowed fall', function () {
    $m = fallTable(['respawnNeedsTiles' => false, 'maxDeaths' => 1], 3);
    $m->dealDamage(2, 99, 1);
    expect($m->players[2]->eliminated)->toBeTrue();
    $m = fallTable(['respawnNeedsTiles' => false, 'maxDeaths' => 2], 3);
    $m->dealDamage(2, 99, 1);
    expect($m->players[2]->eliminated)->toBeFalse();
});
