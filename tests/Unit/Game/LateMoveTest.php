<?php

use App\Game\Cards\CardRegistry;
use App\Game\Cards\Deck;
use App\Game\Engine\GameMatch;
use App\Game\Engine\Phase;
use App\Game\Engine\RuleViolation;
use App\Game\Hex\Hex;
use App\Game\Rules\RuleSet;
use Random\Engine\Mt19937;
use Random\Randomizer;

/** Player 1 (a Marksman, speed 3, with the Steady Aim perk) is at the start of their Move phase. */
function lateTable(): GameMatch
{
    $r = CardRegistry::default();
    $deck = fn () => Deck::fromDefinitions(array_fill(0, 20, 'plan-ahead'));
    [$m] = GameMatch::start(RuleSet::default(['startingHand' => 0, 'freeMovement' => false, 'terrain' => false]), [1, 2], [1 => $r->championStats('marksman'), 2 => $r->championStats('warden')], [1 => $deck(), 2 => $deck()], $r, new Randomizer(new Mt19937(1)));
    $m->players[1]->hex = new Hex(0, 0);
    $m->players[2]->hex = new Hex(3, 0);

    return $m;
}

it('lets a player put their move off until after their cards, one Speed short', function () {
    $m = lateTable();
    expect($m->phase)->toBe(Phase::Move)->and($m->remainingMovement(1))->toBe(3);
    $m->moveLater(1);

    expect($m->phase)->toBe(Phase::Play)->and($m->lateMove)->toBeTrue()->and($m->remainingMovement(1))->toBe(2)
        ->and($m->reachableHexes(1))->not->toBeEmpty();
    $m->move(1, [new Hex(-1, 0), new Hex(-2, 0)]);
    expect($m->players[1]->hex->key())->toBe('-2,0')->and($m->remainingMovement(1))->toBe(0);
    expect(fn () => $m->move(1, [new Hex(-3, 0)]))->toThrow(RuleViolation::class);
});

it('does not allow it after moving, nor a move in the Play phase after moving first', function () {
    $m = lateTable();
    $m->move(1, [new Hex(-1, 0)]);
    expect(fn () => $m->moveLater(1))->toThrow(RuleViolation::class, 'already moved');
    $m->endMovePhase(1);
    expect($m->lateMove)->toBeFalse()->and($m->reachableHexes(1))->toBe([])
        ->and(fn () => $m->move(1, [new Hex(-2, 0)]))->toThrow(RuleViolation::class, 'play phase');
});

it('gives up Steady Aim when the move is put off', function () {
    $m = lateTable();
    expect($m->rangeOf(1))->toBe(3);       // base 2 + steady aim, unmoved
    $m->moveLater(1);
    expect($m->rangeOf(1))->toBe(2);
});

it('resets at the next turn and survives saving', function () {
    $m = lateTable();
    $m->moveLater(1);
    $copy = GameMatch::fromArray($m->toArray(), CardRegistry::default());
    expect($copy->lateMove)->toBeTrue()->and($copy->remainingMovement(1))->toBe(2);
    $copy->endTurn(1);
    expect($copy->lateMove)->toBeFalse();
});
