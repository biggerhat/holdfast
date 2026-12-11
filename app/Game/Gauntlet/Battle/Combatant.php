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

    /** Healing received is halved until this tick. */
    public int $woundUntil = 0;

    /** Takes this percent more damage until a tick. */
    public int $sunderPct = 0;

    public int $sunderUntil = 0;

    /** Rules from traits, the unit's passive and its star perks, summed by name. @var array<string, int> */
    public array $rules = [];

    /** Permanent attack percent earned by kills. */
    public int $killPct = 0;

    /** The unit's role (it decides who the unit goes for). */
    public string $role = '';

    /** How its basic attack works: `['kind' => 'normal']` or one of UnitRegistry::ATTACKS with its parameters. @var array<string, mixed> */
    public array $attackKind = ['kind' => 'normal'];

    /** Basic attacks made so far (for every Nth attack and for the crit roll). */
    public int $attacks = 0;

    /** Attacks aimed at it so far (for its evade rolls). */
    public int $faced = 0;

    /** What its crit rolls are named after: the same for a unit and its mirror image. */
    public string $critKey = '';

    /** Called in by an ultimate (a drone, a barricade): not one of the board's units, so the fight is not lost or won on it. */
    public bool $summoned = false;

    /** The tick a summoned unit leaves the fight (0: it stays until it falls). */
    public int $expires = 0;

    /** Who last hurt it (the id of a unit on the other side): the kill goes to them. */
    public ?int $lastHitBy = null;

    public bool $revived = false;

    public bool $lowWardUsed = false;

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
        public readonly int $energyPerSecond = 0,
        public readonly int $armor = 0,
        public readonly int $critPct = 0,
        public readonly int $critDmgPct = 150,
    ) {
        $this->hp = $maxHp;
        $this->energy = $startEnergy;
    }

    /** An action interval as it is now: sped up or slowed down while a status lasts. */
    public function interval(int $base, int $t, int $extraPct = 0): int
    {
        $pct = ($this->speedUntil > $t ? $this->speedPct : 0) + $extraPct;

        return $pct === 0 ? $base : max(1, intdiv($base * 100, max(25, 100 + $pct)));
    }

    public function attackAt(int $t): int
    {
        $pct = ($this->buffUntil > $t ? $this->buffPct : 0) + $this->killPct + min(100, ($this->rules['ramp_pct'] ?? 0) * intdiv($t, 10));

        return $pct === 0 ? $this->attack : intdiv($this->attack * (100 + $pct), 100);
    }

    public function alive(): bool
    {
        return $this->hp > 0 && ! $this->removed;
    }
}
