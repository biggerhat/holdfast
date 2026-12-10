<?php

namespace App\Game\Gauntlet\Run;

use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Randomness with nothing to save: the nth draw of a run is a pure function of the run's seed and n, so a stored run
 * (a count of draws made) can be reloaded and carry on exactly as it would have.
 */
final class Rand
{
    /**
     * A whole number from 0 up to but not including $max.
     *
     * The seed is cut to 31 bits before the multiplication: the result is the same for every seed (the product is only ever used mod 2^31),
     * but a big random seed times 1000003 no longer overflows into a float.
     */
    public static function draw(int $seed, int $n, int $max): int
    {
        return (new Randomizer(new Mt19937(((($seed & 0x7FFFFFFF) * 1000003) + $n) & 0x7FFFFFFF)))->getInt(0, max(0, $max - 1));
    }
}
