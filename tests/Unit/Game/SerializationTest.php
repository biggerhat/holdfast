<?php

use App\Game\Cards\CardRegistry;
use App\Game\Engine\GameMatch;
use App\Game\Hex\Hex;
use App\Game\Rules\RuleSet;
use Random\Engine\Mt19937;
use Random\Randomizer;

function viaJson(GameMatch $m, CardRegistry $r): GameMatch
{
    return GameMatch::fromArray(json_decode(json_encode($m->toArray()), true), $r);
}

it('round-trips a match through JSON without losing anything', function () {
    $r = CardRegistry::default();
    $decks = [1 => $r->buildDeck('warden', 'commander', 'ironclad-industries'), 2 => $r->buildDeck('warden', 'commander', 'ironclad-industries')];
    [$m] = GameMatch::start(RuleSet::default(['defeat' => 'permanent', 'energyPerTurn' => 3]), [1, 2], [1 => $r->championStats('warden'), 2 => $r->championStats('warden')], $decks, $r, new Randomizer(new Mt19937(9)));
    $m->move(1, [new Hex(2, 0)]);
    $m->endMovePhase(1);
    $m->dealDamage(2, 4, 1);
    $m->board->makeUnclaimable(new Hex(0, 0));

    $copy = viaJson($m, $r);
    expect($copy->toArray())->toBe($m->toArray())
        ->and($copy->rules->defeat)->toBe($m->rules->defeat)
        ->and($copy->rules->boardRadiusByPlayers)->toBe($m->rules->boardRadiusByPlayers)
        ->and($copy->activePlayerId())->toBe(1)
        ->and($copy->remainingMovement(1))->toBe($m->remainingMovement(1))
        ->and($copy->board->isClaimable(new Hex(0, 0)))->toBeFalse();
});

it('keeps playing correctly after a reload', function () {
    $r = CardRegistry::default();
    $deck = fn () => $r->buildDeck('warden', 'commander', 'ironclad-industries');
    [$m] = GameMatch::start(RuleSet::default(['terrain' => false]), [1, 2], [], [1 => $deck(), 2 => $deck()], $r, new Randomizer(new Mt19937(2)));
    $m = viaJson($m, $r);
    $m->move(1, [new Hex(2, 0), new Hex(1, 0)]);
    $m->endTurn(1);
    $m = viaJson($m, $r);
    expect($m->activePlayerId())->toBe(2)->and($m->players[1]->hex->key())->toBe('1,0')->and($m->board->countOwnedBy(1))->toBe(3)
        ->and($m->players[2]->deck->hand)->toHaveCount(5);
});
