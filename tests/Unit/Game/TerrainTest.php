<?php

use App\Game\Board\Board;
use App\Game\Board\MapGenerator;
use App\Game\Board\Terrain;
use App\Game\Cards\CardRegistry;
use App\Game\Cards\CardTarget;
use App\Game\Engine\GameMatch;
use App\Game\Engine\Phase;
use App\Game\Engine\RuleViolation;
use App\Game\Hex\Hex;
use App\Game\Hex\HexGrid;
use App\Game\Rules\RuleSet;

function terrainBoard(int $radius): Board
{
    $b = new Board(HexGrid::hexagon($radius));
    MapGenerator::apply($b, $radius);
    foreach ($b->grid->cells() as $h) {
        if ($h->distanceTo(new Hex(0, 0)) === 2 && min(abs($h->q), abs($h->r), abs($h->s())) === 1) {
            $b->setTerrain($h, Terrain::Mountain);   // bare rock is placed by hand now: generated maps use walls
        }
    }

    return $b;
}

/** A duel on the real map, players placed by hand, player 1 holding the given cards in the Play phase. */
function terrainDuel(array $hand1, Hex $one, Hex $two, bool $play = false): GameMatch
{
    $m = rtable([1 => $hand1, 2 => []], terrain: true);
    $m->players[1]->hex = $one;
    $m->players[2]->hex = $two;
    // rtable hands over after the Move phase; these tests want a fresh Move phase
    if (! $play) {
        $m->phase = Phase::Move;
        $m->moved = 0;
    }

    return $m;
}

describe('the generated map', function () {
    it('has a Reactor Core in the middle ringed by Forest', function (int $radius) {
        $b = terrainBoard($radius);
        expect($b->terrainAt(new Hex(0, 0)))->toBe(Terrain::ReactorCore);
        foreach ((new Hex(0, 0))->ring(1) as $h) {
            expect($b->terrainAt($h))->toBe(Terrain::Forest);
        }
    })->with([3, 4, 5]);

    it('looks the same from every corner and in mirror image', function (int $radius) {
        $b = terrainBoard($radius);
        foreach ($b->grid->cells() as $h) {
            $rot = new Hex(-$h->r, $h->q + $h->r);          // 60 degrees
            $mirror = new Hex($h->r, $h->q);               // reflection across a corner lane
            expect($b->terrainAt($rot))->toBe($b->terrainAt($h))->and($b->terrainAt($mirror))->toBe($b->terrainAt($h));
        }
    })->with([3, 4, 5]);

    it('leaves every non-mountain tile reachable from every start corner', function (int $radius) {
        $b = terrainBoard($radius);
        $start = (new Hex(0, 0))->neighbor(0);
        for ($i = 1; $i < $radius; $i++) {
            $start = $start->neighbor(0);
        }
        $seen = [$start->key() => true];
        $queue = [$start];
        while ($queue) {
            $h = array_shift($queue);
            foreach ($b->grid->neighbors($h) as $n) {
                if ($b->isPassable($n) && ! isset($seen[$n->key()])) {
                    $seen[$n->key()] = true;
                    $queue[] = $n;
                }
            }
        }
        $passable = array_filter($b->grid->cells(), fn (Hex $h) => $b->isPassable($h));
        expect(count($seen))->toBe(count($passable));
    })->with([3, 4, 5]);

    it('keeps every start corner plain, and gives each corner one Energy Well beside it', function (int $radius) {
        $b = terrainBoard($radius);
        for ($dir = 0; $dir < 6; $dir++) {
            $corner = new Hex(0, 0);
            for ($i = 0; $i < $radius; $i++) {
                $corner = $corner->neighbor($dir);
            }
            expect($b->terrainAt($corner))->toBe(Terrain::Plain);
        }
        expect($b->tilesOf(Terrain::EnergyWell))->toHaveCount(12);
    })->with([3, 4, 5]);

    it('does not count mountains toward the win total', function () {
        $b = terrainBoard(3);
        expect($b->tilesOf(Terrain::Mountain))->toHaveCount(6)->and($b->claimableCount())->toBe(37 - 6)
            ->and($b->isClaimable($b->tilesOf(Terrain::Mountain)[0]))->toBeFalse();
    });

    it('survives being saved and reloaded', function () {
        $b = terrainBoard(4);
        $copy = Board::fromArray(HexGrid::hexagon(4), json_decode(json_encode($b->toArray()), true));
        expect($copy->toArray())->toEqual($b->toArray());
    });

    it('can be switched off', function () {
        [$m] = GameMatch::start(RuleSet::default(['terrain' => false]), [1, 2]);
        expect($m->board->tilesOf(Terrain::Mountain))->toBe([])->and($m->board->claimableCount())->toBe(37);
    });
});

describe('movement', function () {
    it('cannot enter a mountain', function () {
        $m = terrainDuel([], new Hex(2, 0), new Hex(-3, 0));
        expect(fn () => $m->move(1, [new Hex(1, 1)]))->toThrow(RuleViolation::class, 'cannot be entered')
            ->and($m->players[1]->hex->key())->toBe('2,0');
        expect(array_map(fn ($h) => $h->key(), $m->reachableHexes(1)))->not->toContain('1,1');
    });

    it('charges 2 to enter a forest', function () {
        $m = terrainDuel([], new Hex(2, 0), new Hex(-3, 0));
        $m->move(1, [new Hex(1, 0)]);                  // forest ring: costs all of Speed 2
        expect($m->players[1]->hex->key())->toBe('1,0')->and($m->remainingMovement(1))->toBe(0);
    });

    it('rejects a path that costs more than the Speed left', function () {
        $m = terrainDuel([], new Hex(2, 0), new Hex(-3, 0));
        expect(fn () => $m->move(1, [new Hex(1, 0), new Hex(0, 0)]))->toThrow(RuleViolation::class, 'further');   // 2 + 1 = 3 > 2
        $m->move(1, [new Hex(3, 0)]);                                                                              // an ordinary step still works
    });

    it('offers reachable hexes that respect terrain cost', function () {
        $m = terrainDuel([], new Hex(2, 0), new Hex(-3, 0));
        $keys = array_map(fn ($h) => $h->key(), $m->reachableHexes(1));
        expect($keys)->toContain('1,0')->not->toContain('0,0');
    });
});

describe('objectives and discoveries', function () {
    it('pays the Reactor Core owner Energy at the start of their turn', function () {
        $m = terrainDuel([], new Hex(2, 0), new Hex(-3, 0));
        $m->board->claim(new Hex(0, 0), 2);
        $m->players[2]->energy = 2;
        $events = $m->endTurn(1);                    // player 2's turn begins: first turn gains no base Energy
        expect($m->players[2]->energy)->toBe(3)->and(collect($events)->firstWhere('type', 'turn_started')->data['energy_gained'])->toBe(1);
        $m->endTurn(2);
        $m->endTurn(1);
        expect($m->players[2]->energy)->toBe(6);   // base 3 plus the core would make 3 + 3 + 1 = 7: held at the cap
    });

    it('pays nothing to someone who does not own it', function () {
        $m = terrainDuel([], new Hex(2, 0), new Hex(-3, 0));
        $m->players[2]->energy = 2;
        $m->endTurn(1);
        expect($m->players[2]->energy)->toBe(2);
    });

    it('lets the owner lose it: a flip takes the bonus away', function () {
        $m = terrainDuel([], new Hex(2, 0), new Hex(-3, 0));
        $m->board->claim(new Hex(0, 0), 2);
        $m->board->flip(new Hex(0, 0), 1);
        $m->players[2]->energy = 2;
        $m->endTurn(1);
        expect($m->players[2]->energy)->toBe(2);
    });

    it('gives the first Champion on an Energy Well 2 Energy and then it is plain', function () {
        $m = terrainDuel([], new Hex(3, 0), new Hex(-3, 0));
        $m->players[1]->energy = 3;
        expect($m->board->terrainAt(new Hex(2, 1)))->toBe(Terrain::EnergyWell);
        $events = $m->move(1, [new Hex(2, 1)]);
        expect($m->players[1]->energy)->toBe(5)->and(rtypes($events))->toContain('energy_well_tapped')
            ->and($m->board->terrainAt(new Hex(2, 1)))->toBe(Terrain::Plain);
    });

    it('only pays once', function () {
        $m = terrainDuel([], new Hex(3, 0), new Hex(-3, 0));
        $m->players[1]->energy = 3;
        $m->move(1, [new Hex(2, 1)]);
        $m->move(1, [new Hex(3, 0)]);
        expect($m->players[1]->energy)->toBe(5);
    });

    it('caps well Energy at the Energy cap', function () {
        $m = terrainDuel([], new Hex(3, 0), new Hex(-3, 0));
        $m->players[1]->energy = 5;
        $events = $m->move(1, [new Hex(2, 1)]);
        expect($m->players[1]->energy)->toBe(6)->and(collect($events)->firstWhere('type', 'energy_well_tapped')->data['amount'])->toBe(1);
    });
});

describe('line of sight', function () {
    it('is blocked by a mountain between shooter and target', function () {
        $m = terrainDuel(['orbital-strike'], new Hex(2, 0), new Hex(0, 2), play: true);
        expect($m->canSee(new Hex(2, 0), new Hex(0, 2)))->toBeFalse();
        expect(fn () => $m->playCard(1, 1, new CardTarget(player: 2)))->toThrow(RuleViolation::class, 'line of sight')
            ->and($m->cardOptions(1, 1)['players'])->toBe([]);
    });

    it('is symmetric', function () {
        $m = terrainDuel([], new Hex(2, 0), new Hex(0, 2));
        $b = $m->board;
        foreach ([[new Hex(2, 0), new Hex(0, 2)], [new Hex(3, 0), new Hex(-1, 3)], [new Hex(2, -2), new Hex(-2, 2)], [new Hex(0, 3), new Hex(0, -3)]] as [$x, $y]) {
            expect($m->canSee($x, $y))->toBe($m->canSee($y, $x));
        }
    });

    it('is open along a corner lane and between neighbours', function () {
        $m = terrainDuel(['orbital-strike'], new Hex(3, 0), new Hex(0, 0), play: true);
        expect($m->canSee(new Hex(3, 0), new Hex(0, 0)))->toBeTrue()->and($m->canSee(new Hex(2, 0), new Hex(1, 1)))->toBeTrue();
        $m->playCard(1, 1, new CardTarget(player: 2));   // range 3, straight down the lane
        expect($m->pending)->not->toBeNull();
    });

    it('fizzles a card whose target stepped behind cover in response', function () {
        $m = terrainDuel(['orbital-strike'], new Hex(2, 0), new Hex(1, 0), play: true);
        $m->playCard(1, 1, new CardTarget(player: 2));
        $m->players[2]->hex = new Hex(0, 2);            // in range 3, but the mountain at 1,1 now hides them
        $before = $m->players[2]->health;
        $m->passReaction(2);
        expect($m->players[2]->health)->toBe($before);
    });
});

it('loads saved games that have no terrain section', function () {
    [$m] = GameMatch::start(RuleSet::default(['terrain' => false]), [1, 2]);
    $data = json_decode(json_encode($m->toArray()), true);
    unset($data['board']['terrain']);
    expect(GameMatch::fromArray($data, CardRegistry::default())->board->tilesOf(Terrain::Mountain))->toBe([]);
});
