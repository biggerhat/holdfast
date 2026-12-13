<?php

use App\Game\Board\Board;
use App\Game\Board\MapGenerator;
use App\Game\Board\Maps;
use App\Game\Board\Terrain;
use App\Game\Cards\CardRegistry;
use App\Game\Cards\CardTarget;
use App\Game\Cards\Deck;
use App\Game\Engine\GameMatch;
use App\Game\Engine\Phase;
use App\Game\Engine\RuleViolation;
use App\Game\Hex\Hex;
use App\Game\Hex\HexGrid;
use App\Game\Rules\RuleSet;
use Random\Engine\Mt19937;
use Random\Randomizer;

/** A two-player table on a plain hexagon with no terrain, with the given cards in the first player's hand. */
function wallTable(array $hand = [], string $first = 'marksman', string $second = 'revenant', bool $play = true): GameMatch
{
    $r = CardRegistry::default();
    $deck = fn (array $h) => Deck::fromDefinitions([...$h, ...array_fill(0, 20, 'plan-ahead')]);
    [$m] = GameMatch::start(RuleSet::default(['startingHand' => 0, 'terrain' => false]), [1, 2], [1 => $r->championStats($first), 2 => $r->championStats($second)], [1 => $deck($hand), 2 => $deck([])], $r, new Randomizer(new Mt19937(1)));
    $d = $m->players[1]->deck;
    $d->hand = $hand ? range(1, count($hand)) : [];
    $d->draw = array_values(array_diff(array_keys($d->cards), $d->hand));
    $m->gainEnergy(1, 10);
    $m->players[1]->hex = new Hex(0, 0);
    $m->players[2]->hex = new Hex(2, 0);
    $m->hasMoved = true;
    if ($play) {
    }

    return $m;
}

it('keys an edge the same whichever way round it is given, and only between neighbours', function () {
    $b = new Board(HexGrid::hexagon(2));
    $b->addWall(new Hex(0, 0), new Hex(1, 0));
    expect($b->hasWall(new Hex(1, 0), new Hex(0, 0)))->toBeTrue()->and($b->hasWall(new Hex(0, 0), new Hex(0, 1)))->toBeFalse();
    expect(fn () => $b->addWall(new Hex(0, 0), new Hex(2, 0)))->toThrow(InvalidArgumentException::class);
});

it('survives being saved and reloaded', function () {
    $m = wallTable();
    $m->board->addWall(new Hex(0, 0), new Hex(1, 0));
    $again = GameMatch::fromArray(json_decode(json_encode($m->toArray()), true), CardRegistry::default());
    expect($again->board->hasWall(new Hex(1, 0), new Hex(0, 0)))->toBeTrue();
});

it('stops a Champion walking across a wall, and routes it round', function () {
    $m = wallTable([], 'marksman', 'revenant', play: false);
    $m->board->addWall(new Hex(0, 0), new Hex(0, 1));
    expect(fn () => $m->move(1, [new Hex(0, 1)]))->toThrow(RuleViolation::class, 'wall');
    // round the end of the wall it is a few steps, and the walk is allowed
    $m->move(1, [new Hex(-1, 1), new Hex(-1, 2), new Hex(0, 2)]);
    expect($m->players[1]->hex->key())->toBe('0,2');
});

it('hides a target behind a wall from an ordinary card but not from one that pierces', function () {
    $m = wallTable(['snap-shot', 'jam-signals'], 'marksman');
    $m->players[2]->hex = new Hex(2, 0);
    $m->board->addWall(new Hex(1, 0), new Hex(2, 0));
    expect($m->cardOptions(1, 1)['players'])->toBe([])                       // Snap Shot cannot go through
        ->and($m->cardOptions(1, 2)['players'])->toBe([2]);                  // Jam Signals pierces walls
    expect(fn () => $m->playCard(1, 1, new CardTarget(player: 2)))->toThrow(RuleViolation::class, 'line of sight');
});

it('lets a wall away from the line leave the shot alone', function () {
    $m = wallTable(['snap-shot']);
    $m->board->addWall(new Hex(0, 1), new Hex(1, 1));
    expect($m->cardOptions(1, 1)['players'])->toBe([2]);
});

it('stops a push at a wall, with the same bruise as hitting rock', function () {
    $m = wallTable([], 'graviton');
    $m->players[2]->hex = new Hex(1, 0);
    $m->board->addWall(new Hex(1, 0), new Hex(2, 0));
    $hp = $m->players[2]->health;
    $m->forceMove(1, 2, 'push', 2);
    expect($m->players[2]->hex->key())->toBe('1,0')->and($m->players[2]->health)->toBe($hp - $m->rules->collisionDamage);
});

it('stops a pull at a wall without hurting anyone', function () {
    $m = wallTable([], 'graviton');
    $m->players[2]->hex = new Hex(3, 0);
    $m->board->addWall(new Hex(3, 0), new Hex(2, 0));
    $hp = $m->players[2]->health;
    $m->forceMove(1, 2, 'pull', 2);
    expect($m->players[2]->hex->key())->toBe('3,0')->and($m->players[2]->health)->toBe($hp);
});

it('keeps the players of a wall apart for adjacent-enemy effects', function () {
    $m = wallTable();
    $m->players[2]->hex = new Hex(1, 0);
    expect($m->adjacentFoes(1))->toBe([2]);
    $m->board->addWall(new Hex(0, 0), new Hex(1, 0));
    expect($m->adjacentFoes(1))->toBe([]);
});

it('lets drones fly over walls, though their shots still need to pierce them', function () {
    $m = wallTable([], 'swarmkeeper', 'revenant', play: false);
    $m->board->addWall(new Hex(0, 0), new Hex(0, 1));
    $m->deployDrone(1, new Hex(0, 1));                                   // launched across the wall
    $m->board->addWall(new Hex(0, 1), new Hex(0, 2));
    $m->moveDrone(1, new Hex(0, 1), new Hex(0, 2));                      // and flown over another
    expect($m->players[1]->drones)->toBe(['0,2']);
});

it('stops a ram at a wall', function () {
    $m = wallTable([], 'warden');
    $m->players[2]->hex = new Hex(3, 0);
    expect($m->ramPath(1, 2))->not->toBeNull();
    $m->board->addWall(new Hex(1, 0), new Hex(2, 0));
    expect($m->ramPath(1, 2))->toBeNull();
});

describe('the generated maps', function () {
    it('wall every two-player shape in mirrored pairs, and never wall a start in', function (string $map) {
        $found = 0;
        foreach (range(1, 40) as $seed) {
            $layout = Maps::layout($map, 2, 4, $seed);
            $board = new Board($layout['grid']);
            Maps::decorate($board, $layout['starts'], $seed, $map);
            $found += count($board->walls());
            foreach ($board->walls() as $edge) {
                [$a, $b] = array_map(Hex::fromKey(...), explode('|', $edge));
                expect($board->hasWall(new Hex(-$a->q, -$a->r), new Hex(-$b->q, -$b->r)))->toBeTrue("{$map} {$seed} {$edge} has no mirror");
            }
            expect(Maps::walkable($board, $layout['starts']))->toBeTrue("{$map} seed {$seed}: some tile cannot be reached");
        }
        expect($found)->toBeGreaterThan(0);
    })->with(['ruins', 'random', 'fortress', 'ring', 'corridor']);

    it('builds the Fortress keep with gates on the two lanes through the middle', function () {
        $layout = Maps::layout('fortress', 2, 3, 3);
        $board = new Board($layout['grid']);
        Maps::decorate($board, $layout['starts'], 3, 'fortress');
        expect(count($board->walls()))->toBeGreaterThanOrEqual(8)
            ->and($board->hasWall(new Hex(1, 0), new Hex(2, 0)))->toBeFalse()      // the gates are on the line between the starts
            ->and($board->hasWall(new Hex(-1, 0), new Hex(-2, 0)))->toBeFalse();
    });

    it('keeps the whole Fortress keep standing, clearing a mountain that would seal a gate instead', function () {
        $core = new Hex(0, 0);
        // seeds 150, 292 and 858 used to roll mountains that sealed the keep, which was then torn down
        foreach ([150, 216, 292, 608, 610, 784, 858, ...range(1, 60)] as $seed) {
            $layout = Maps::layout('fortress', 2, 3, $seed);
            $board = new Board($layout['grid']);
            Maps::decorate($board, $layout['starts'], $seed, 'fortress');
            $keep = 0;
            foreach ($board->walls() as $edge) {
                [$a, $b] = array_map(Hex::fromKey(...), explode('|', $edge));
                $keep += [$a->distanceTo($core), $b->distanceTo($core)] === [1, 2] || [$a->distanceTo($core), $b->distanceTo($core)] === [2, 1] ? 1 : 0;
            }
            expect($keep)->toBe(14, "fortress seed {$seed}")
                ->and(Maps::walkable($board, $layout['starts']))->toBeTrue("fortress seed {$seed}");
        }
    });

    it('puts walls beside the lanes of the classic board from ring 4 out, the same from every corner', function () {
        $board = new Board(HexGrid::hexagon(5));
        MapGenerator::apply($board, 5);
        expect($board->walls())->not->toBe([]);
        $rotate = fn (Hex $h) => new Hex(-$h->r, -$h->s());   // a sixty degree turn
        foreach ($board->walls() as $edge) {
            [$a, $b] = array_map(Hex::fromKey(...), explode('|', $edge));
            expect($board->hasWall($rotate($a), $rotate($b)))->toBeTrue();
        }
    });
});

it('lets a retreat go only to open ground that no wall or rock cuts off', function () {
    $m = wallTable([], 'marksman', 'revenant', play: false);
    $m->players[1]->hex = new Hex(0, 0);
    $legal = fn () => array_map(fn ($h) => $h->key(), (new ReflectionMethod($m, 'retreatHexes'))->invoke($m, 1));
    expect($legal())->toContain('1,0')->toContain('0,1');
    $m->board->addWall(new Hex(0, 0), new Hex(1, 0));
    $m->board->setTerrain(new Hex(0, 1), Terrain::Mountain);
    expect($legal())->not->toContain('1,0')->not->toContain('0,1')->toContain('-1,0');
});

it('ends the match after the round limit, with the most tiles winning', function () {
    $r = CardRegistry::default();
    $deck = fn () => Deck::fromDefinitions(array_fill(0, 20, 'plan-ahead'));
    [$m] = GameMatch::start(RuleSet::default(['roundLimit' => 3, 'overloadFromRound' => 0, 'terrain' => false, 'startingHand' => 0]), [1, 2], [1 => $r->championStats('shade'), 2 => $r->championStats('revenant')], [1 => $deck(), 2 => $deck()], $r, new Randomizer(new Mt19937(1)));
    for ($i = 0; $i < 20 && ! $m->isFinished(); $i++) {
        $p = $m->activePlayerId();
        $m->endTurn($p);
    }
    expect($m->isFinished())->toBeTrue()->and($m->round)->toBe(4);
});

it('hurts only the player strictly behind on tiles once the Overload starts', function () {
    $r = CardRegistry::default();
    $deck = fn () => Deck::fromDefinitions(array_fill(0, 20, 'plan-ahead'));
    [$m] = GameMatch::start(RuleSet::default(['lateSeatTiles' => 0, 'respawnNeedsTiles' => false, 'roundLimit' => 0, 'overloadFromRound' => 2, 'terrain' => false, 'startingHand' => 0]), [1, 2], [1 => $r->championStats('shade'), 2 => $r->championStats('revenant')], [1 => $deck(), 2 => $deck()], $r, new Randomizer(new Mt19937(1)));
    $m->round = 2;
    $m->board->claim(new Hex(1, 0), 1);
    $m->board->claim(new Hex(2, 0), 1);
    $hp = [1 => $m->players[1]->health, 2 => $m->players[2]->health];
    $events = (new ReflectionMethod($m, 'overload'))->invoke($m, 1);
    expect($events)->toBe([])->and($m->players[1]->health)->toBe($hp[1]);
    (new ReflectionMethod($m, 'overload'))->invoke($m, 2);
    expect($m->players[2]->health)->toBe($hp[2] - 1);
});

it('lets a player the Overload defeats come back at the start of their own turn', function () {
    $r = CardRegistry::default();
    $deck = fn () => Deck::fromDefinitions(array_fill(0, 20, 'plan-ahead'));
    [$m] = GameMatch::start(RuleSet::default(['lateSeatTiles' => 0, 'respawnNeedsTiles' => false, 'roundLimit' => 0, 'overloadFromRound' => 1, 'terrain' => false, 'startingHand' => 0]), [1, 2], [1 => $r->championStats('shade'), 2 => $r->championStats('revenant')], [1 => $deck(), 2 => $deck()], $r, new Randomizer(new Mt19937(1)));
    $m->board->claim(new Hex(1, 0), 1);
    $m->board->claim(new Hex(2, 0), 1);
    $m->board->claim(new Hex(3, 0), 1);
    $m->board->claim(new Hex(-1, 0), 2);
    $m->players[2]->health = 1;
    $m->endTurn(1);
    expect($m->activePlayerId())->toBe(2)->and($m->phase)->toBe(Phase::Respawn)->and($m->players[2]->isDefeated())->toBeTrue();
});

it('lets an Aeronaut walk past walls that stop everyone else, but not shoot through them', function () {
    $r = CardRegistry::default();
    $deck = fn () => Deck::fromDefinitions(array_fill(0, 20, 'plan-ahead'));
    [$m] = GameMatch::start(RuleSet::default(['terrain' => false, 'startingHand' => 0]), [1, 2], [1 => $r->championStats('aeronaut'), 2 => $r->championStats('shade')], [1 => $deck(), 2 => $deck()], $r, new Randomizer(new Mt19937(1)));
    $m->players[1]->hex = new Hex(0, 0);
    $m->players[2]->hex = new Hex(-3, 3);
    $m->board->addWall(new Hex(0, 0), new Hex(1, 0));
    expect(array_map(fn (Hex $h) => $h->key(), $m->reachableHexes(1)))->toContain('1,0');
    $m->move(1, [new Hex(1, 0)]);
    expect($m->players[1]->hex->key())->toBe('1,0');
    expect($m->board->wallBetween(new Hex(1, 0), new Hex(0, 0)))->toBeTrue();   // the wall is still there for cards: only walking ignores it
});
