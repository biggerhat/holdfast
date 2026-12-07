<?php

namespace App\Game\Engine;

use App\Game\Hex\Hex;
use InvalidArgumentException;

/** Starting corners on a hexagonal board, spread as far apart as the player count allows. */
final class StartPositions
{
    /** Which of the six corners (by direction index) each player count uses, in seat order. */
    private const CORNERS = [
        2 => [0, 3],
        3 => [0, 2, 4],
        4 => [0, 1, 3, 4],
        5 => [0, 1, 2, 3, 4],
        6 => [0, 1, 2, 3, 4, 5],
    ];

    /** @return list<Hex> */
    public static function for(int $players, int $radius): array
    {
        $corners = self::CORNERS[$players] ?? throw new InvalidArgumentException("No start positions for {$players} players.");
        $origin = new Hex(0, 0);

        return array_map(function (int $dir) use ($origin, $radius) {
            $hex = $origin;
            for ($i = 0; $i < $radius; $i++) {
                $hex = $hex->neighbor($dir);
            }

            return $hex;
        }, $corners);
    }
}
