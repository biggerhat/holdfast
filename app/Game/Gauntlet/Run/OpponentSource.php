<?php

namespace App\Game\Gauntlet\Run;

/** Where a run gets the board it fights, when it is not made up: the saved boards of other runs. */
interface OpponentSource
{
    /**
     * A board for this round, on side B of the arena, close in power to the one given, or null when there is none.
     * It must never be a board from the run with this seed.
     *
     * @return ?array{label: string, units: list<array{unit: string, hex: string, star: int}>, walls: list<string>}
     */
    public function ghost(int $round, int $power, int $seed): ?array;
}
