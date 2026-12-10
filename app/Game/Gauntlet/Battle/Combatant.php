<?php

namespace App\Game\Gauntlet\Battle;

use App\Game\Hex\Hex;

/** One unit in one fight. Mutable: the simulator changes it tick by tick. */
final class Combatant
{
    public int $hp;

    public int $ward = 0;

    public int $energy;

    /** The first tick this unit may act again. */
    public int $nextAct = 0;

    public ?int $target = null;

    /** Removed from the board (its death has been processed). */
    public bool $removed = false;

    /** Cannot act before this tick. */
    public int $stunUntil = 0;

    /** Signed percent change of attack and move speed (a haste is positive, a slow negative) while a status lasts. */
    public int $speedPct = 0;

    public int $speedUntil = 0;

    /** Enemies go for this unit first until this tick. */
    public int $tauntUntil = 0;

    /** Takes no damage until this tick. */
    public int $immuneUntil = 0;

    /** Heals for this percent of the damage it deals, until a tick. */
    public int $vampPct = 0;

    public int $vampUntil = 0;

    /** Extra attack, in percent, until a tick. */
    public int $buffPct = 0;

    public int $buffUntil = 0;

    /** @var list<array{amount: int, next: int, until: int, from: int}> damage over time: a hit every second */
    public array $dots = [];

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
        public readonly int $maxEnergy,
        public readonly int $energyPerAttack,
        public readonly ?array $ability,
        public readonly int $starPct,
        int $startEnergy,
        public readonly int $energyPerHit = 0,
    ) {
        $this->hp = $maxHp;
        $this->energy = $startEnergy;
    }

    /** An action interval as it is now: sped up or slowed down while a status lasts. */
    public function interval(int $base, int $t): int
    {
        if ($this->speedUntil > $t && $this->speedPct !== 0) {
            return max(1, intdiv($base * 100, 100 + $this->speedPct));
        }

        return $base;
    }

    public function attackAt(int $t): int
    {
        return $this->buffUntil > $t ? intdiv($this->attack * (100 + $this->buffPct), 100) : $this->attack;
    }

    public function alive(): bool
    {
        return $this->hp > 0 && ! $this->removed;
    }
}
