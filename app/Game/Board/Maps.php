<?php

namespace App\Game\Board;

use App\Game\Hex\Hex;
use App\Game\Hex\HexGrid;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Board shapes for a two-player match. Every shape is point-symmetric about the centre hex (a hex and the one opposite it
 * are interchangeable), so neither seat is better placed: the two starts sit opposite each other and terrain comes in pairs.
 * Matches with more than two players always use the classic hexagon.
 */
final class Maps
{
    /** @var array<string, string> id => label */
    public const NAMES = [
        'classic' => 'Classic hexagon',
        'corridor' => 'Corridor: a long strip, start to start',
        'ring' => 'Ring: a hole in the middle',
        'ruins' => 'Ruins: a hexagon pocked with holes',
        'fortress' => 'Fortress: a walled keep in the middle',
        'random' => 'Random: a new shape every game',
    ];

    public static function isKnown(string $map): bool
    {
        return isset(self::NAMES[$map]);
    }

    /** Whether the map is anything but the classic hexagon for this many players. */
    public static function isCustom(string $map, int $players): bool
    {
        return $players === 2 && $map !== 'classic' && self::isKnown($map);
    }

    /** @return array{grid: HexGrid, starts: list<Hex>} */
    public static function layout(string $map, int $players, int $radius, int $seed): array
    {
        if (! self::isCustom($map, $players)) {
            return ['grid' => HexGrid::hexagon($radius), 'starts' => StartPositions::for($players, $radius)];
        }
        for ($attempt = 0; $attempt < 50; $attempt++) {
            $rng = new Randomizer(new Mt19937($seed + $attempt * 7919));
            $made = match ($map) {
                'corridor' => self::corridor(),
                'ring' => self::ring(),
                'ruins' => self::ruins($rng),
                'fortress' => self::fortress(),
                default => self::blob($rng),
            };
            if ($made !== null && self::connected($made['cells'], $made['starts'][0], fn () => true)) {
                return ['grid' => new HexGrid(array_map(Hex::fromKey(...), array_keys($made['cells']))), 'starts' => $made['starts']];
            }
        }

        return ['grid' => HexGrid::hexagon($radius), 'starts' => StartPositions::for($players, $radius)];
    }

    /** Terrain for a custom board, in mirrored pairs, with the two starts joined by passable ground. */
    public static function decorate(Board $board, array $starts, int $seed, string $map = 'random'): void
    {
        $origin = new Hex(0, 0);
        $rng = new Randomizer(new Mt19937($seed ^ 0x5BD1E995));
        $keys = array_map(fn (Hex $h) => $h->key(), $board->grid->cells());
        sort($keys);
        $plan = [];
        foreach ($keys as $key) {
            $h = Hex::fromKey($key);
            $twin = new Hex(-$h->q, -$h->r);
            if ($key >= $twin->key() || ! $board->grid->contains($twin)) {
                continue;
            }
            $nearStart = false;
            foreach ($starts as $s) {
                $nearStart = $nearStart || $h->distanceTo($s) <= 1 || $twin->distanceTo($s) <= 1;
            }
            if ($nearStart) {
                continue;
            }
            $roll = $rng->getInt(0, 99);
            $terrain = match (true) {
                $roll < 5 => Terrain::Mountain,   // walls do most of the blocking now: bare rock is rare
                $roll < 25 => Terrain::Forest,
                $roll < 29 => Terrain::EnergyWell,
                $roll < 31 => Terrain::CommsArray,
                default => Terrain::Plain,
            };
            if ($terrain !== Terrain::Plain) {
                $plan[] = [$h, $twin, $terrain];
            }
        }
        $apply = function (bool $mountains) use ($board, $plan, $origin) {
            foreach ($plan as [$a, $b, $t]) {
                $t = $t === Terrain::Mountain && ! $mountains ? Terrain::Forest : $t;
                $board->setTerrain($a, $t);
                $board->setTerrain($b, $t);
            }
            if ($board->grid->contains($origin)) {
                $board->setTerrain($origin, Terrain::ReactorCore);
            }
        };
        $apply(true);
        $open = [];
        foreach ($board->grid->cells() as $h) {
            if ($board->isPassable($h)) {
                $open[$h->key()] = true;
            }
        }
        if (! self::connected($open, $starts[0], fn () => true) || ! isset(self::reach($open, $starts[0])[$starts[1]->key()])) {
            foreach ($plan as [$a, $b, $t]) {
                if ($t === Terrain::Mountain) {
                    $board->setTerrain($a, Terrain::Forest);
                    $board->setTerrain($b, Terrain::Forest);
                }
            }
        }
        self::wall($board, $starts, $seed, $map);
    }

    /** Walls, in mirrored pairs so neither start is favoured, never touching a start and never cutting the two starts apart. */
    private static function wall(Board $board, array $starts, int $seed, string $map): void
    {
        $rng = new Randomizer(new Mt19937($seed ^ 0x1B873593));
        $pairs = [];
        $keep = $map === 'fortress';
        foreach ($board->grid->cells() as $a) {
            foreach ($a->neighbors() as $b) {
                if (! $board->grid->contains($b) || strcmp($a->key(), $b->key()) >= 0) {
                    continue;
                }
                $ta = new Hex(-$a->q, -$a->r);
                $tb = new Hex(-$b->q, -$b->r);
                if (Board::edgeKey($a, $b) === Board::edgeKey($ta, $tb)) {
                    continue;
                }
                $nearStart = false;
                foreach ($starts as $s) {
                    $nearStart = $nearStart || min($a->distanceTo($s), $b->distanceTo($s), $ta->distanceTo($s), $tb->distanceTo($s)) <= 1;
                }
                $core = new Hex(0, 0);
                $ring = fn (Hex $x, Hex $y) => ($x->distanceTo($core) === 1 && $y->distanceTo($core) === 2) || ($x->distanceTo($core) === 2 && $y->distanceTo($core) === 1);
                // the keep's wall: a ring around the middle with four gates: one at each end of the line between the starts and one at each end of the cross line
                $gate = $keep && (($a->r === 0 && $b->r === 0) || ($a->q === 0 && $b->q === 0));
                $isKeep = $keep && $ring($a, $b) && ! $gate;
                if ($isKeep) {
                    $pairs[] = [[$a, $b], [$ta, $tb], true];
                } elseif (! $nearStart && ! ($ring($a, $b) && $keep) && $rng->getInt(0, 99) < ($keep ? 5 : 7)) {
                    $pairs[] = [[$a, $b], [$ta, $tb], false];
                }
            }
        }
        $pairs = $rng->shuffleArray($pairs);
        foreach ($pairs as [$e, $t]) {
            $board->addWall(...$e);
            $board->addWall(...$t);
        }
        // never wall the two starts apart: take random walls down until they can walk to each other, and every open tile can be reached
        // walls come off the end of this list: the random ones first, the keep's last
        $loose = array_merge(array_values(array_filter($pairs, fn ($p) => $p[2])), array_values(array_filter($pairs, fn ($p) => ! $p[2])));
        while (! self::walkable($board, $starts) && $loose !== []) {
            // the fortress keeps its keep: once only keep walls are left, a mountain sealing a gate turns to forest instead
            if ($keep && end($loose)[2] && self::clearMountains($board)) {
                continue;
            }
            [$e, $t] = array_pop($loose);
            $board->removeWall(...$e);
            $board->removeWall(...$t);
        }
    }

    /** Turns every mountain into forest (terrain is laid in mirrored pairs, so this keeps the board symmetric); false if there were none. */
    private static function clearMountains(Board $board): bool
    {
        $cleared = false;
        foreach ($board->grid->cells() as $h) {
            if ($board->terrainAt($h) === Terrain::Mountain) {
                $board->setTerrain($h, Terrain::Forest);
                $cleared = true;
            }
        }

        return $cleared;
    }

    /** Every open tile can be reached from the first start, walking round walls. */
    public static function walkable(Board $board, array $starts): bool
    {
        $open = [];
        foreach ($board->grid->cells() as $h) {
            if ($board->isPassable($h)) {
                $open[$h->key()] = true;
            }
        }
        $seen = [$starts[0]->key() => true];
        $queue = [$starts[0]];
        while ($queue) {
            $h = array_shift($queue);
            foreach ($h->neighbors() as $n) {
                if (isset($open[$n->key()]) && ! isset($seen[$n->key()]) && ! $board->hasWall($h, $n)) {
                    $seen[$n->key()] = true;
                    $queue[] = $n;
                }
            }
        }

        return count($seen) === count($open);
    }

    /** @return array{cells: array<string, true>, starts: list<Hex>} */
    private static function fortress(): array
    {
        $cells = [];
        foreach ((new Hex(0, 0))->within(3) as $h) {
            $cells[$h->key()] = true;
        }

        return ['cells' => $cells, 'starts' => StartPositions::for(2, 3)];
    }

    /** @return array{cells: array<string, true>, starts: list<Hex>} */
    private static function corridor(): array
    {
        $cells = [];
        foreach ((new Hex(0, 0))->within(5) as $h) {
            if (abs($h->r) <= 2) {
                $cells[$h->key()] = true;
            }
        }

        return ['cells' => $cells, 'starts' => [new Hex(-5, 0), new Hex(5, 0)]];
    }

    /** @return array{cells: array<string, true>, starts: list<Hex>} */
    private static function ring(): array
    {
        $cells = [];
        foreach ((new Hex(0, 0))->within(4) as $h) {
            if ($h->distanceTo(new Hex(0, 0)) > 1) {
                $cells[$h->key()] = true;
            }
        }

        return ['cells' => $cells, 'starts' => StartPositions::for(2, 4)];
    }

    /** @return array{cells: array<string, true>, starts: list<Hex>}|null */
    private static function ruins(Randomizer $rng): ?array
    {
        $starts = StartPositions::for(2, 3);
        $cells = [];
        foreach ((new Hex(0, 0))->within(3) as $h) {
            $cells[$h->key()] = true;
        }
        $pairs = array_values(array_filter((new Hex(0, 0))->within(3), fn (Hex $h) => $h->key() < (new Hex(-$h->q, -$h->r))->key() && $h->distanceTo($starts[0]) > 1 && $h->distanceTo($starts[1]) > 1));
        $pairs = $rng->shuffleArray($pairs);
        foreach (array_slice($pairs, 0, 4) as $h) {
            $twin = new Hex(-$h->q, -$h->r);
            $left = $cells;
            unset($left[$h->key()], $left[$twin->key()]);
            if (self::connected($left, $starts[0], fn () => true) && isset(self::reach($left, $starts[0])[$starts[1]->key()])) {
                $cells = $left;
            }
        }

        return ['cells' => $cells, 'starts' => $starts];
    }

    /** @return array{cells: array<string, true>, starts: list<Hex>}|null */
    private static function blob(Randomizer $rng): ?array
    {
        $origin = new Hex(0, 0);
        $cells = [$origin->key() => true];
        $target = $rng->getInt(34, 44);
        for ($i = 0; $i < 400 && count($cells) < $target; $i++) {
            $frontier = [];
            foreach (array_keys($cells) as $k) {
                foreach (Hex::fromKey($k)->neighbors() as $n) {
                    if (! isset($cells[$n->key()]) && $n->distanceTo($origin) <= 5) {
                        $frontier[$n->key()] = $n;
                    }
                }
            }
            if ($frontier === []) {
                break;
            }
            $pick = array_values($frontier)[$rng->getInt(0, count($frontier) - 1)];
            $cells[$pick->key()] = true;
            $cells[(new Hex(-$pick->q, -$pick->r))->key()] = true;
        }
        $far = 0;
        $starts = null;
        foreach (array_keys($cells) as $k) {
            $h = Hex::fromKey($k);
            $d = $h->distanceTo($origin);
            if ($d > $far || ($d === $far && $rng->getInt(0, 1) === 1)) {
                [$far, $starts] = [$d, [$h, new Hex(-$h->q, -$h->r)]];
            }
        }

        return $far >= 4 && count($cells) >= 30 ? ['cells' => $cells, 'starts' => $starts] : null;
    }

    /** @param  array<string, true>  $cells @return array<string, true> */
    private static function reach(array $cells, Hex $from): array
    {
        $seen = [$from->key() => true];
        $queue = [$from];
        while ($queue) {
            $h = array_shift($queue);
            foreach ($h->neighbors() as $n) {
                if (isset($cells[$n->key()]) && ! isset($seen[$n->key()])) {
                    $seen[$n->key()] = true;
                    $queue[] = $n;
                }
            }
        }

        return $seen;
    }

    /** Every cell can be walked to from $from. */
    private static function connected(array $cells, Hex $from, callable $ok): bool
    {
        return count(self::reach($cells, $from)) === count($cells);
    }
}
