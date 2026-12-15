<?php

namespace App\Game\Siege;

use App\Game\Board\Board;
use App\Game\Board\MapGenerator;
use App\Game\Board\Terrain;
use App\Game\Hex\Hex;
use App\Game\Hex\HexGrid;

/**
 * The Siege board: the classic Holdfast map (`MapGenerator`), the Reactor Core to hold in the middle and the enemy
 * coming in from the six corners down the walled lanes. Walking a tile takes a unit its move time, twice that in Forest.
 */
final class SiegeMap
{
    public readonly Board $board;

    public function __construct(public readonly int $radius)
    {
        $this->board = new Board(HexGrid::hexagon($radius));
        MapGenerator::apply($this->board, $radius);
    }

    public static function core(): Hex
    {
        return new Hex(0, 0);
    }

    /** @return list<Hex> the six corners, in turn around the board: lane 0 to 5 */
    public function spawns(): array
    {
        $r = $this->radius;

        return [new Hex($r, -$r), new Hex($r, 0), new Hex(0, $r), new Hex(-$r, $r), new Hex(-$r, 0), new Hex(0, -$r)];
    }

    /** May something be built here: on the board, not the core, a corner or Mountain. */
    public function buildable(Hex $hex): bool
    {
        if (! $this->board->grid->contains($hex) || $hex->equals(self::core()) || $this->board->terrainAt($hex) === Terrain::Mountain) {
            return false;
        }
        foreach ($this->spawns() as $s) {
            if ($s->equals($hex)) {
                return false;
            }
        }

        return true;
    }

    public function stepCost(Hex $to): int
    {
        return $this->board->terrainAt($to) === Terrain::Forest ? 2 : 1;
    }

    /**
     * How far each tile is from the core, counting Forest twice, through open tiles only and never across a wall.
     *
     * @param  array<string, true>  $blocked  tiles nobody may walk on
     * @param  array<string, true>  $edges  barricades: edges (`Board::edgeKey`) nobody may walk across
     * @return array<string, int>
     */
    public function distances(array $blocked, array $edges = []): array
    {
        $core = self::core();
        $dist = [$core->key() => 0];
        $queue = new \SplPriorityQueue;
        $queue->setExtractFlags(\SplPriorityQueue::EXTR_DATA);
        $queue->insert($core, 0);
        while (! $queue->isEmpty()) {
            /** @var Hex $at */
            $at = $queue->extract();
            foreach ($at->neighbors() as $n) {
                if (! $this->board->grid->contains($n) || isset($blocked[$n->key()]) || $this->board->terrainAt($n) === Terrain::Mountain || $this->board->hasWall($at, $n) || isset($edges[Board::edgeKey($at, $n)])) {
                    continue;
                }
                // walking from n to at costs what entering at costs
                $d = $dist[$at->key()] + ($at->equals($core) ? 1 : $this->stepCost($at));
                if (! isset($dist[$n->key()]) || $d < $dist[$n->key()]) {
                    $dist[$n->key()] = $d;
                    $queue->insert($n, -$d);
                }
            }
        }

        return $dist;
    }

    /**
     * The tile a walker on `from` goes to next: the neighbour nearest the core, ties broken the same way every time.
     *
     * @param  array<string, int>  $dist
     * @param  array<string, true>  $edges  barricades in the way
     */
    public function next(Hex $from, array $dist, array $edges = []): ?Hex
    {
        $best = null;
        $bestD = PHP_INT_MAX;
        foreach ($from->neighbors() as $n) {
            $k = $n->key();
            if (! isset($dist[$k]) || $this->board->hasWall($from, $n) || isset($edges[Board::edgeKey($from, $n)])) {
                continue;
            }
            if ($dist[$k] < $bestD || ($dist[$k] === $bestD && strcmp($k, $best?->key() ?? '') < 0)) {
                [$best, $bestD] = [$n, $dist[$k]];
            }
        }

        return $best;
    }
}
