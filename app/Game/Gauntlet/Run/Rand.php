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
    /** A whole number from 0 up to but not including $max. */
    public static function draw(int $seed, int $n, int $max): int
    {
        return (new Randomizer(new Mt19937((($seed * 1000003) + $n) & 0x7FFFFFFF)))->getInt(0, max(0, $max - 1));
    }
}
