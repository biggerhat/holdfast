<?php

namespace App\Game\Board;

use App\Game\Hex\Hex;

/**
 * Lays out terrain by ring and position, so every map is identical from each of the six corners
 * (and its mirror image): nobody's start is better for being where it is.
 *
 *   centre        Reactor Core, the objective
 *   ring 1        Forest around the core
 *   ring 2        Mountains between the six approaches, leaving the corner-to-centre lanes open
 *   even rings 4+ Walls beside each lane (a wall across the ring on either side of it), Forest between the approaches
 *   odd rings 3+  Forest in the same places
 *   ring 2        a Communications Array on each corner lane
 *   outer ring    Energy Wells beside each corner
 *
 * "Position" is the smallest of a hex's three cube coordinates in absolute value: 0 on a corner lane, growing toward mid-edge.
 */
final class MapGenerator
{
    public static function apply(Board $board, int $radius): void
    {
        foreach ($board->grid->cells() as $hex) {
            $terrain = self::terrainFor($hex, $radius);
            if ($terrain !== Terrain::Plain) {
                $board->setTerrain($hex, $terrain);
            }
        }
        // a wall across the ring on each side of every lane, where bare rock used to stand: the same from every corner
        foreach ($board->grid->cells() as $hex) {
            $d = $hex->distanceTo(new Hex(0, 0));
            if ($d < 4 || $d >= $radius || $d % 2 !== 0 || min(abs($hex->q), abs($hex->r), abs($hex->s())) !== 1) {
                continue;
            }
            foreach ($hex->neighbors() as $n) {
                if ($board->grid->contains($n) && $n->distanceTo(new Hex(0, 0)) === $d && min(abs($n->q), abs($n->r), abs($n->s())) === 0) {
                    $board->addWall($hex, $n);
                }
            }
        }
    }

    public static function terrainFor(Hex $hex, int $radius): Terrain
    {
        $d = $hex->distanceTo(new Hex(0, 0));
        $m = min(abs($hex->q), abs($hex->r), abs($hex->s()));

        return match (true) {
            $d === 0 => Terrain::ReactorCore,
            $d === 1 => Terrain::Forest,
            $d === 2 && $m === 0 => Terrain::CommsArray,
            $d === $radius => $m === 1 ? Terrain::EnergyWell : Terrain::Plain,
            $m === 1 && $d === 2 => Terrain::Mountain,   // one ring of bare rock beside the core: walls do the blocking farther out
            $m === 1 => Terrain::Forest,
            default => Terrain::Plain,
        };
    }
}
