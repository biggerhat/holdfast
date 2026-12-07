<?php

namespace App\Game\Rules;

use App\Game\Hex\Hex;

final readonly class DefeatOutcome
{
    public function __construct(
        /** The defeated player is out of the match. */
        public bool $eliminated,
        /** If not eliminated, they return at the start of their next turn. */
        public bool $respawnsNextTurn,
        /** The tile the Champion fell on, and who owns it now (null = neutral). */
        public Hex $fellOn,
        public ?int $tileNowOwnedBy,
        /** The killer earns their "defeated an opponent" trigger (e.g. Champion Energy gain). */
        public bool $killerRewarded,
    ) {}
}
