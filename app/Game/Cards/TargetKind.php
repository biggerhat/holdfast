<?php

namespace App\Game\Cards;

enum TargetKind: string
{
    /** Needs no choice. */
    case None = 'none';
    /** Affects the player's own Champion or surroundings. */
    case Self = 'self';
    /** An enemy Champion within range. */
    case Enemy = 'enemy';
    /** A hex within range of your Champion. */
    case Tile = 'tile';
}
