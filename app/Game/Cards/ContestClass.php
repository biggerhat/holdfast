<?php

namespace App\Game\Cards;

/** Whether a card can start a Power Struggle (guide section 6). Stored now, used when Power Struggle is built. */
enum ContestClass: string
{
    case Uncontested = 'uncontested';
    case Contestable = 'contestable';
    case HighStakes = 'high_stakes';
}
