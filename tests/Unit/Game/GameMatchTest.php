<?php

use App\Game\Cards\CardRegistry;
use App\Game\Engine\ChampionStats;
use App\Game\Engine\GameMatch;
use App\Game\Engine\Phase;
use App\Game\Engine\RuleViolation;
use App\Game\Engine\StartPositions;
use App\Game\Hex\Hex;
use App\Game\Rules\RuleSet;

function duel(array $rules = [], array $stats = []): GameMatch
{
    [$m] = GameMatch::start(RuleSet::default(['terrain' => false, 'freeMovement' => false, ...$rules]), [1, 2], $stats);

    return $m;
}

function types(array $events): array
{
    return array_map(fn ($e) => $e->type, $events);
}

/** Walk a Champion along a straight line of hexes toward $to using single-turn moves, ignoring the other player. */
function pathTo(Hex $from, Hex $to): array
{
    return array_slice($from->lineTo($to), 1);
}

it('starts a duel on a 37-hex board at opposite corners with the start tiles claimed', function () {
    $m = duel();
    expect($m->board->grid->size())->toBe(37)
        ->and($m->players[1]->hex->key())->toBe('3,0')
        ->and($m->players[2]->hex->key())->toBe('-3,0')
        ->and($m->players[1]->hex->distanceTo($m->players[2]->hex))->toBe(6)
        ->and($m->board->ownerOf($m->players[1]->hex))->toBe(1)
        ->and($m->board->ownerOf($m->players[2]->hex))->toBe(2)
        ->and($m->activePlayerId())->toBe(1)
        ->and($m->phase)->toBe(Phase::Move);
});

it('gives every supported player count distinct corners on the right board', function (int $n, int $size) {
    [$m] = GameMatch::start(RuleSet::default(['freeMovement' => false]), range(1, $n));
    $starts = array_map(fn ($p) => $p->startHex->key(), $m->players);
    expect($m->board->grid->size())->toBe($size)->and(array_unique($starts))->toHaveCount($n);
})->with([[2, 37], [3, 61], [4, 61], [5, 91], [6, 91]]);

it('rejects unsupported player counts', fn () => StartPositions::for(1, 3))->throws(InvalidArgumentException::class);

it('uses starting Energy on the first turn and gains per turn afterwards, capped', function () {
    $m = duel();
    expect($m->players[1]->energy)->toBe(3);
    $m->endTurn(1);
    expect($m->players[2]->energy)->toBe(3);
    $m->endTurn(2);
    expect($m->players[1]->energy)->toBe(6); // 3 + 3
    $m->endTurn(1);
    $m->endTurn(2);
    expect($m->players[1]->energy)->toBe(6); // capped, not 12
});

it('can be set so the first turn also gains Energy', function () {
    expect(duel(['firstTurnGainsEnergy' => true])->players[1]->energy)->toBe(6);
});

it('moves up to Speed and claims every tile stepped on', function () {
    $m = duel(); // vanguard, speed 2
    $path = [new Hex(2, 0), new Hex(1, 0)];
    $events = $m->move(1, $path);
    expect($m->players[1]->hex->key())->toBe('1,0')
        ->and($m->board->ownerOf(new Hex(2, 0)))->toBe(1)
        ->and($m->board->ownerOf(new Hex(1, 0)))->toBe(1)
        ->and($m->board->countOwnedBy(1))->toBe(3)
        ->and(types($events))->toBe(['champion_moved', 'tile_claimed', 'tile_claimed']);
});

it('takes ownership of an opponent tile by entering it, and reports the previous owner', function () {
    $m = duel(['firstTurnGainsEnergy' => true], [1 => ChampionStats::infiltrator()]);
    $m->board->claim(new Hex(2, 0), 2);
    $events = $m->move(1, [new Hex(2, 0)]);
    expect($m->board->ownerOf(new Hex(2, 0)))->toBe(1)
        ->and($events[1]->data['previous_owner'])->toBe(2);
});

it('splits movement across calls but never exceeds Speed in a turn', function () {
    $m = duel();
    $m->move(1, [new Hex(2, 0)]);
    expect($m->remainingMovement(1))->toBe(1);
    $m->move(1, [new Hex(1, 0)]);
    expect($m->remainingMovement(1))->toBe(0);
    $m->move(1, [new Hex(0, 0)]);
})->throws(RuleViolation::class, 'further');

it('rejects bad paths and changes nothing', function (array $path, string $why) {
    $m = duel([], [1 => ChampionStats::infiltrator()]);
    try {
        $m->move(1, $path);
        $this->fail('expected a violation');
    } catch (RuleViolation $e) {
        expect($e->getMessage())->toContain($why);
    }
    expect($m->players[1]->hex->key())->toBe('3,0')->and($m->board->countOwnedBy(1))->toBe(1)->and($m->moved)->toBe(0);
})->with([
    'empty' => [[], 'at least one'],
    'jump' => [[new Hex(1, 0)], 'adjacent'],
    'off board' => [[new Hex(4, 0)], 'off the board'],
    'doubles back' => [[new Hex(2, 0), new Hex(3, 0)], 'cross itself'],
]);

it('cannot enter an occupied hex', function () {
    $m = duel();
    $m->players[2]->hex = new Hex(2, 0);
    $m->move(1, [new Hex(2, 0)]);
})->throws(RuleViolation::class, 'occupied');

it('enforces turn order and phase', function () {
    $m = duel();
    expect(fn () => $m->move(2, [new Hex(-2, 0)]))->toThrow(RuleViolation::class, 'not your turn');
    $m->endMovePhase(1);
    expect($m->phase)->toBe(Phase::Play)
        ->and(fn () => $m->move(1, [new Hex(2, 0)]))->toThrow(RuleViolation::class, 'play phase');
    expect(fn () => $m->endTurn(99))->toThrow(RuleViolation::class, 'not in this match');
});

it('passes the turn around, counting rounds', function () {
    [$m] = GameMatch::start(RuleSet::default(), [1, 2, 3]);
    $m->endTurn(1);
    $m->endTurn(2);
    expect($m->activePlayerId())->toBe(3)->and($m->round)->toBe(1);
    $m->endTurn(3);
    expect($m->activePlayerId())->toBe(1)->and($m->round)->toBe(2);
});

it('wins on territory at the end of the turn that reaches the threshold', function () {
    $m = duel();
    $need = $m->rules->tilesToWin($m->board->claimableCount()); // 19 of 37
    $mine = 1;
    foreach ($m->board->grid->cells() as $h) {
        if ($mine < $need - 1 && $m->board->ownerOf($h) === null) {
            $m->board->claim($h, 1);
            $mine++;
        }
    }
    expect($m->board->countOwnedBy(1))->toBe($need - 1);
    $m->move(1, [new Hex(2, 0)]); // may already be owned; make sure it is the tile that tips it over
    if ($m->board->countOwnedBy(1) < $need) {
        $m->board->claim(new Hex(1, 0), 1);
    }
    $events = $m->endTurn(1);
    expect($m->winner)->toBe(1)->and(types($events))->toBe(['turn_ended', 'match_won'])
        ->and(fn () => $m->endTurn(2))->toThrow(RuleViolation::class, 'over');
});

it('does not win one tile short', function () {
    $m = duel();
    $need = $m->rules->tilesToWin($m->board->claimableCount());
    $n = 1;
    foreach ($m->board->grid->cells() as $h) {
        if ($n < $need - 1 && $m->board->ownerOf($h) === null) {
            $m->board->claim($h, 1);
            $n++;
        }
    }
    $m->endTurn(1);
    expect($m->winner)->toBeNull();
});

describe('drawing up to the max hand size at the start of a turn', function () {
    /** Player 2's second turn begins: how many cards do they hold, given they start it holding $held? */
    function handOnSecondTurn(int $held, int $bonus = 0): int
    {
        $m = rtable([1 => [], 2 => array_fill(0, $held, 'energy-strike')]);
        $m->players[2]->handSizeBonus = $bonus;
        $m->endTurn(1);        // player 2's first turn: no draw
        $m->endTurn(2);
        $m->endTurn(1);        // player 2's second turn begins and they draw up

        return count($m->players[2]->deck->hand);
    }

    it('tops an empty hand up to the max', fn () => expect(handOnSecondTurn(0))->toBe(5));
    it('draws only the shortfall', fn () => expect(handOnSecondTurn(3))->toBe(5));
    it('draws nothing when already full', fn () => expect(handOnSecondTurn(5))->toBe(5));
    it('does not discard down when over the max', fn () => expect(handOnSecondTurn(9))->toBe(9));
    it('follows a per-player hand size bonus', function () {
        expect(handOnSecondTurn(3, bonus: 2))->toBe(7)->and(handOnSecondTurn(3, bonus: -2))->toBe(3);
    });
    it('reports the hand size and survives saving', function () {
        $m = rtable([1 => [], 2 => []]);
        $m->players[2]->handSizeBonus = 1;
        $copy = GameMatch::fromArray(json_decode(json_encode($m->toArray()), true), CardRegistry::default());
        expect($copy->maxHandSize(2))->toBe(6)->and($copy->maxHandSize(1))->toBe(5);
    });
});
