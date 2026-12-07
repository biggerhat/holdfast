<?php

namespace App\Game\Rules;

/** What happens to a Champion that is reduced to 0 Health. The guide leaves this open, so it is a setting. */
enum Defeat: string
{
    /** Out of the match immediately. */
    case Permanent = 'permanent';

    /** Always comes back; nobody is ever eliminated by combat. */
    case Respawn = 'respawn';

    /** Comes back at an owned tile, unless the player has none left, in which case they are out. */
    case RespawnOrEliminate = 'respawn_or_eliminate';
}
