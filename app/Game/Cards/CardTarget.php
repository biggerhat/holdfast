<?php

namespace App\Game\Cards;

use App\Game\Hex\Hex;

/** The choice a player makes when playing a card: an enemy player, a hex, or nothing. */
final readonly class CardTarget
{
    public function __construct(public ?int $player = null, public ?Hex $hex = null, /** an equipment instance, for cards that destroy one */ public ?int $item = null) {}
}
