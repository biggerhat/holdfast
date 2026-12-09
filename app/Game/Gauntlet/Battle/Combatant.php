<?php

namespace App\Game\Gauntlet\Battle;

use App\Game\Hex\Hex;

/** One unit in one fight. Mutable: the simulator changes it tick by tick. */
final class Combatant
{
    public int $hp;

    public int $ward = 0;

    public int $mana;

    /** The first tick this unit may act again. */
    public int $nextAct = 0;

    public ?int $target = null;

    /** Removed from the board (its death has been processed). */
    public bool $removed = false;

    /** @param  array<string, mixed>|null  $ability */
    public function __construct(
        public readonly int $id,
        public readonly string $side,
        public readonly string $unit,
        public readonly int $star,
        public Hex $hex,
        public readonly int $maxHp,
        public readonly int $attack,
        public readonly int $range,
        public readonly int $attackInterval,
        public readonly int $moveInterval,
        public readonly int $maxMana,
        public readonly int $manaPerAttack,
        public readonly ?array $ability,
        public readonly int $starPct,
        int $startMana,
    ) {
        $this->hp = $maxHp;
        $this->mana = $startMana;
    }

    public function alive(): bool
    {
        return $this->hp > 0 && ! $this->removed;
    }
}
