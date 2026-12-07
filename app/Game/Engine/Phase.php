<?php

namespace App\Game\Engine;

/** Where the active player is in their turn. Refresh and Finish are instantaneous, so they have no phase. */
enum Phase: string
{
    /** A defeated Champion must be placed before anything else. */
    case Respawn = 'respawn';
    case Move = 'move';
    case Play = 'play';
}
