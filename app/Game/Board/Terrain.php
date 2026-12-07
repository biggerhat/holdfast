<?php

namespace App\Game\Board;

/** What a tile is made of. Plain tiles are not stored at all. */
enum Terrain: string
{
    case Plain = 'plain';
    /** Cannot be entered or claimed, and blocks line of sight. Does not count toward the win total. */
    case Mountain = 'mountain';
    /** Costs 2 to enter. Slows an approach to the middle without closing it. */
    case Forest = 'forest';
    /** Objective: whoever owns it gains a little Energy at the start of their turn. */
    case ReactorCore = 'reactor_core';
    /** Discovery: the first Champion to step on it gains Energy, then it is plain ground. */
    case EnergyWell = 'energy_well';
    /** Objective: whoever owns it can see enemy traps within a few hexes of it. */
    case CommsArray = 'comms_array';

    public function passable(): bool
    {
        return $this !== self::Mountain;
    }

    public function claimable(): bool
    {
        return $this !== self::Mountain;
    }

    public function moveCost(): int
    {
        return $this === self::Forest ? 2 : 1;
    }

    public function blocksSight(): bool
    {
        return $this === self::Mountain;
    }
}
