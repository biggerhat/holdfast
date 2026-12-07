<?php

namespace App\Game\Cards;

enum CardType: string
{
    case Action = 'action';
    case Reaction = 'reaction';
    case Item = 'item';
}
