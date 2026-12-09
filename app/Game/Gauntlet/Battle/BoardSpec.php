<?php

namespace App\Game\Gauntlet\Battle;

use App\Game\Board\HexMap;
use App\Game\Gauntlet\UnitRegistry;
use App\Game\Hex\Hex;
use InvalidArgumentException;

/**
 * Boards and walls written as text, for the command line and the replay page.
 *
 * A board is comma-separated unit ids, each optionally followed by *2 or *3 for its stars, placed in the side's
 * deployment zone from the tiles nearest the middle outward: `ram-frame*2,thornkeeper,husk`.
 * Walls are `q,r|q,r` pairs separated by spaces.
 */
final class BoardSpec
{
    /** @return list<array{unit: string, hex: string, star: int}> */
    public static function board(string $side, string $spec, UnitRegistry $registry): array
    {
        $zone = Arena::zone($side);
        $board = [];
        foreach (array_values(array_filter(array_map('trim', explode(',', $spec)))) as $i => $part) {
            [$unit, $star] = array_pad(explode('*', $part), 2, '1');
            $registry->unit($unit);
            if (! in_array($star, ['1', '2', '3'], true)) {
                throw new InvalidArgumentException("{$part}: a unit is 1 to 3 stars.");
            }
            if (! isset($zone[$i])) {
                throw new InvalidArgumentException('Side '.strtoupper($side)." has no room for {$part}.");
            }
            $board[] = ['unit' => $unit, 'hex' => $zone[$i]->key(), 'star' => (int) $star];
        }

        return $board;
    }

    public static function addWalls(HexMap $map, string $spec): void
    {
        foreach (array_filter(preg_split('/\s+/', trim($spec)) ?: []) as $edge) {
            $pair = explode('|', $edge);
            if (count($pair) !== 2) {
                throw new InvalidArgumentException("A wall is two tiles joined by |, not {$edge}.");
            }
            try {
                [$x, $y] = array_map(Hex::fromKey(...), $pair);
            } catch (\Throwable) {
                throw new InvalidArgumentException("A wall is two tiles like 0,1|0,0, not {$edge}.");
            }
            $map->addWall($x, $y);
        }
    }
}
