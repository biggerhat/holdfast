<?php

namespace App\Game\Gauntlet\Battle;

use App\Game\Board\HexMap;
use App\Game\Board\Terrain;
use App\Game\Hex\Hex;
use App\Game\Hex\HexGrid;

/**
 * Where fights happen: a radius-3 hexagon. Side A deploys on the rows r >= 1, side B on r <= -1, which is A's half
 * reflected through the centre, so neither side is better placed. The row between them is open ground with the
 * Reactor Core in the middle and a Forest at either end of its middle stretch.
 */
final class Arena
{
    public const RADIUS = 3;

    public static function standard(): HexMap
    {
        $map = new HexMap(HexGrid::hexagon(self::RADIUS));
        $map->setTerrain(new Hex(0, 0), Terrain::ReactorCore);
        $map->setTerrain(new Hex(2, 0), Terrain::Forest);
        $map->setTerrain(new Hex(-2, 0), Terrain::Forest);

        return $map;
    }

    public static function inZone(string $side, Hex $hex): bool
    {
        return $side === 'a' ? $hex->r >= 1 : $hex->r <= -1;
    }

    /**
     * A side's deployment tiles, the ones nearest the middle first.
     *
     * @return list<Hex>
     */
    public static function zone(string $side): array
    {
        $tiles = array_values(array_filter((new Hex(0, 0))->within(self::RADIUS), fn (Hex $h) => self::inZone($side, $h)));
        usort($tiles, fn (Hex $x, Hex $y) => [abs($x->r), $x->q, $x->r] <=> [abs($y->r), $y->q, $y->r]);

        return $tiles;
    }
}
