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
     * `$extra` prices what a walker would have to break instead of walk round: `tiles` (a structure standing on a tile),
     * `edges` (a barricade on an edge), `tile_steps` (extra time to cross a tile: rubble, a moat, danger from the towers),
     * all in steps. A tile or edge that is in `$blocked` / `$edges` is still a hard wall.
     *
     * @param  array<string, true>  $blocked  tiles nobody may walk on
     * @param  array<string, true>  $edges  barricades: edges (`Board::edgeKey`) nobody may walk across
     * @param  array{tiles?: array<string, float>, edges?: array<string, float>, tile_steps?: array<string, float>}  $extra
     * @return array<string, float|int>
     */
    public function distances(array $blocked, array $edges = [], array $extra = []): array
    {
        $core = self::core();
        $dist = [$core->key() => 0];
        $queue = new \SplPriorityQueue;
        $queue->setExtractFlags(\SplPriorityQueue::EXTR_DATA);
        $queue->insert($core, 0);
        $breakTiles = $extra['tiles'] ?? [];
        $breakEdges = $extra['edges'] ?? [];
        $steps = $extra['tile_steps'] ?? [];
        while (! $queue->isEmpty()) {
            /** @var Hex $at */
            $at = $queue->extract();
            $atKey = $at->key();
            foreach ($at->neighbors() as $n) {
                $edge = Board::edgeKey($at, $n);
                if (! $this->board->grid->contains($n) || isset($blocked[$n->key()]) || $this->board->terrainAt($n) === Terrain::Mountain || $this->board->hasWall($at, $n) || isset($edges[$edge])) {
                    continue;
                }
                // walking from n to at costs what entering at costs (and what breaking whatever stands on it or on the edge takes)
                $d = $dist[$atKey] + ($at->equals($core) ? 1 : $this->stepCost($at) + ($steps[$atKey] ?? 0) + ($breakTiles[$atKey] ?? 0)) + ($breakEdges[$edge] ?? 0);
                if (! isset($dist[$n->key()]) || $d < $dist[$n->key()]) {
                    $dist[$n->key()] = $d;
                    $queue->insert($n, -$d);
                }
            }
        }

        return $dist;
    }

    /**
     * The tile a walker on `from` goes to next: the neighbour with the least left to go, ties broken the same way every time.
     * What it has to cross to get there (a tile's or an edge's break cost, a crowd on the tile) is counted in, and a tile or
     * edge in `$edges` is a wall it cannot cross at all.
     *
     * @param  array<string, float|int>  $dist
     * @param  array<string, true>  $edges  barricades in the way
     * @param  array{tiles?: array<string, float>, edges?: array<string, float>, tile_steps?: array<string, float>}  $extra  the same prices the field was built with
     * @param  array<string, float>  $bias  extra cost of stepping onto a tile right now (a crowd there)
     */
    public function next(Hex $from, array $dist, array $edges = [], array $extra = [], array $bias = []): ?Hex
    {
        $best = null;
        $bestD = INF;
        foreach ($from->neighbors() as $n) {
            $k = $n->key();
            $edge = Board::edgeKey($from, $n);
            if (! isset($dist[$k]) || $this->board->hasWall($from, $n) || isset($edges[$edge])) {
                continue;
            }
            // what is left from k, plus what entering k costs (the core always costs 1)
            $enter = $n->equals(self::core()) ? 1 : $this->stepCost($n) + ($extra['tile_steps'][$k] ?? 0) + ($extra['tiles'][$k] ?? 0);
            $d = $dist[$k] + $enter + ($extra['edges'][$edge] ?? 0) + ($bias[$k] ?? 0);
            if ($d < $bestD - 1e-9 || (abs($d - $bestD) <= 1e-9 && strcmp($k, $best?->key() ?? '') < 0)) {
                [$best, $bestD] = [$n, $d];
            }
        }

        return $best;
    }

    /** What a walker on `from` has to go through to get to the core by way of `n`: the tile's and edge's prices and what is left from there. */
    public function via(Hex $from, Hex $n, array $dist, array $extra = []): float
    {
        $k = $n->key();
        $enter = $n->equals(self::core()) ? 1 : $this->stepCost($n) + ($extra['tile_steps'][$k] ?? 0) + ($extra['tiles'][$k] ?? 0);

        return ($dist[$k] ?? INF) + $enter + ($extra['edges'][Board::edgeKey($from, $n)] ?? 0);
    }
}
