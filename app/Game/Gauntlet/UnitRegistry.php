<?php

namespace App\Game\Gauntlet;

use InvalidArgumentException;

/** The auto-battler's units and traits, read from `resources/game/gauntlet/*.json` and checked as they load. */
final class UnitRegistry
{
    public const EFFECTS = ['damage', 'heal', 'ward', 'push', 'pull', 'stun', 'slow', 'haste', 'taunt', 'immune', 'vamp', 'buff', 'dot', 'energy', 'dash', 'wound', 'sunder', 'summon'];

    /** What a trait tier, a unit's passive or a star perk may do, by name. Every value is a whole number (see Battle). */
    public const RULES = [
        'revive_pct', 'leap', 'swarm_pct', 'cast_stun', 'melee_guard', 'regen_pm', 'thorns_pct', 'opening_ward_pct', 'splash_pct',
        'pierce_pct', 'wounded_bonus_pct', 'wound_on_hit', 'kill_attack_pct', 'ramp_pct', 'lifesteal_pct', 'low_ward_pct',
        'aura_guard_pct', 'opening_energy', 'evade_pct', 'opening_haste', 'aura_energy', 'opening_crit', 'cast_refund', 'slow_aura_pct', 'summon_pct', 'summon_extra', 'opening_stun',
        // where a unit stands decides these: the front row is the one nearest the enemy, the back row the one farthest
        'front_armor', 'front_hp_pct', 'back_attack_pct', 'back_haste_pct', 'opening_push',
    ];

    /** The rules a Coach or Sponsor may also put on every unit you fight. */
    public const ENEMY_RULES = ['opening_stun'];

    /** A `bonus` key that starts with this and names a trait (`counts_hunter`) makes that trait count for more units, if one is on the board. */
    public const COUNTS = 'counts_';

    /** Not carried by a unit: every unit of two stars or more has it, and it is counted by those units (not by distinct unit ids). */
    public const VETERAN = 'veteran';

    /** A unit's traits at its star level: Veteran is added from two stars (if the trait exists). @return list<string> */
    public function traitsFor(string $unit, int $star): array
    {
        $traits = $this->unit($unit)['traits'];

        return $star >= 2 && isset($this->traits[self::VETERAN]) ? [...$traits, self::VETERAN] : $traits;
    }

    /** What a trait counts: Veteran counts every unit (by its slot), any other trait counts distinct unit ids. */
    public static function countKey(string $trait, string|int $slot, string $unit): string|int
    {
        return $trait === self::VETERAN ? $slot : $unit;
    }

    public const ROLES = ['tank', 'bruiser', 'assassin', 'marksman', 'caster', 'support'];

    /** The whole-number parameters each effect needs, besides its target. */
    public const PARAMS = [
        'damage' => ['amount'], 'heal' => ['amount'], 'ward' => ['amount'], 'push' => ['amount'], 'pull' => ['amount'],
        'stun' => ['ticks'], 'slow' => ['pct', 'ticks'], 'haste' => ['pct', 'ticks'], 'taunt' => ['ticks'], 'immune' => ['ticks'],
        'vamp' => ['pct', 'ticks'], 'buff' => ['pct', 'ticks'], 'dot' => ['amount', 'ticks'], 'energy' => ['amount'], 'dash' => [],
        'wound' => ['ticks'], 'sunder' => ['pct', 'ticks'],
        // call units onto free tiles beside the caster: `kind` names them (and their picture); a `move_interval` of 0 never moves,
        // an `attack` of 0 never attacks (a barricade); `lifetime` (ticks, 0 = until it falls) sets how long they stay
        'summon' => ['count', 'hp', 'attack', 'range', 'attack_interval', 'move_interval', 'armor', 'lifetime'],
    ];

    public const TARGETS = ['target', 'self', 'ally_lowest', 'all_allies', 'enemies_near_target', 'enemies_chain'];

    /** What a trait, a Commander or (later) equipment may add: percentages of health, attack and speed, and flat armor and crit. */
    public const BUFFS = ['hp_pct', 'attack_pct', 'attack_speed_pct', 'armor', 'crit_pct', 'crit_dmg_pct'];

    /** How a unit's basic attack works, and the whole-number parameters each kind needs. */
    public const ATTACKS = [
        'normal' => [], 'heavy' => ['every', 'pct'], 'chain' => ['jumps', 'falloff_pct'], 'volley' => ['shots', 'pct'],
        'heal_ally' => ['pct'], 'ward_ally' => ['pct'], 'charge_ally' => ['amount'], 'mark' => ['pct', 'ticks'],
    ];

    private static ?self $default = null;

    /** @var array<string, array<string, mixed>> */
    private array $units = [];

    /** @var array<string, array<string, mixed>> */
    private array $traits = [];

    /** @var array<string, array<string, mixed>> the bosses' beasts: units in every other way, but never in the pool, a shop or a made-up board */
    private array $beasts = [];

    /**
     * @param  list<array<string, mixed>>  $units
     * @param  list<array<string, mixed>>  $traits
     * @param  list<array<string, mixed>>  $beasts
     */
    private function __construct(array $units, array $traits, array $beasts = [])
    {
        foreach ($traits as $trait) {
            $this->addTrait($trait);
        }
        foreach ($units as $unit) {
            $this->addUnit($unit);
        }
        foreach ($beasts as $beast) {
            $this->addUnit($beast);
            $this->beasts[$beast['id']] = $this->units[$beast['id']];
            unset($this->units[$beast['id']]);
        }
    }

    public static function default(): self
    {
        $dir = dirname(__DIR__, 3).'/resources/game/gauntlet';

        return self::$default ??= new self(
            json_decode((string) file_get_contents($dir.'/units.json'), true, 512, JSON_THROW_ON_ERROR),
            json_decode((string) file_get_contents($dir.'/traits.json'), true, 512, JSON_THROW_ON_ERROR),
            json_decode((string) file_get_contents($dir.'/beasts.json'), true, 512, JSON_THROW_ON_ERROR),
        );
    }

    /**
     * @param  list<array<string, mixed>>  $units
     * @param  list<array<string, mixed>>  $traits
     * @param  list<array<string, mixed>>  $beasts
     */
    public static function fromArray(array $units, array $traits = [], array $beasts = []): self
    {
        return new self($units, $traits, $beasts);
    }

    /** A unit or a beast. @return array<string, mixed> */
    public function unit(string $id): array
    {
        return $this->units[$id] ?? $this->beasts[$id] ?? throw new InvalidArgumentException("Unknown unit: {$id}");
    }

    /** The units players buy (beasts are not among them). @return array<string, array<string, mixed>> */
    public function units(): array
    {
        return $this->units;
    }

    /** The beasts that headline the boss rounds. @return array<string, array<string, mixed>> */
    public function beasts(): array
    {
        return $this->beasts;
    }

    /** @return array<string, mixed> */
    public function trait(string $id): array
    {
        return $this->traits[$id] ?? throw new InvalidArgumentException("Unknown trait: {$id}");
    }

    /** @return array<string, array<string, mixed>> */
    public function traits(): array
    {
        return $this->traits;
    }

    /** @param  array<string, mixed>  $trait */
    private function addTrait(array $trait): void
    {
        $id = $trait['id'] ?? throw new InvalidArgumentException('A trait needs an id.');
        if (isset($this->traits[$id])) {
            throw new InvalidArgumentException("Duplicate trait: {$id}");
        }
        if (! in_array($trait['kind'] ?? null, ['theme', 'role', 'class'], true)) {
            throw new InvalidArgumentException("Trait {$id}: kind must be theme, role or class.");
        }
        $last = 0;
        foreach ($trait['tiers'] ?? [] as $tier) {
            if (! is_int($tier['count'] ?? null) || $tier['count'] <= $last) {
                throw new InvalidArgumentException("Trait {$id}: tier counts must rise.");
            }
            $last = $tier['count'];
            $this->checkRules($tier['rules'] ?? [], "Trait {$id}");
            foreach ($tier['buffs'] ?? [] as $buff => $amount) {
                if (! in_array($buff, self::BUFFS, true) || ! is_int($amount)) {
                    throw new InvalidArgumentException("Trait {$id}: unknown buff {$buff}.");
                }
            }
        }
        if ($last === 0) {
            throw new InvalidArgumentException("Trait {$id} needs at least one tier.");
        }
        $this->traits[$id] = $trait;
    }

    /** @param  array<string, mixed>  $unit */
    private function addUnit(array $unit): void
    {
        $id = $unit['id'] ?? throw new InvalidArgumentException('A unit needs an id.');
        if (isset($this->units[$id]) || isset($this->beasts[$id])) {
            throw new InvalidArgumentException("Duplicate unit: {$id}");
        }
        if (! is_int($unit['tier'] ?? null) || $unit['tier'] < 1 || $unit['tier'] > 5) {
            throw new InvalidArgumentException("Unit {$id}: tier must be 1 to 5.");
        }
        foreach (['hp', 'attack', 'range', 'attack_interval', 'move_interval'] as $stat) {
            $value = $unit['stats'][$stat] ?? null;
            if (! is_int($value) || $value < ($stat === 'attack' ? 0 : 1)) {
                throw new InvalidArgumentException("Unit {$id}: stat {$stat} must be a whole number.");
            }
        }
        foreach (['armor', 'crit_pct', 'crit_dmg_pct'] as $stat) {
            if (isset($unit['stats'][$stat]) && (! is_int($unit['stats'][$stat]) || $unit['stats'][$stat] < 0)) {
                throw new InvalidArgumentException("Unit {$id}: stat {$stat} must be a whole number.");
            }
        }
        if (isset($unit['attack'])) {
            $kind = $unit['attack']['kind'] ?? null;
            if (! isset(self::ATTACKS[$kind])) {
                throw new InvalidArgumentException("Unit {$id}: unknown attack {$kind}.");
            }
            foreach (self::ATTACKS[$kind] as $param) {
                if (! is_int($unit['attack'][$param] ?? null) || $unit['attack'][$param] < 0) {
                    throw new InvalidArgumentException("Unit {$id}: attack {$kind} needs a whole number {$param}.");
                }
            }
            if ($kind === 'mark' && ! in_array($unit['attack']['status'] ?? null, ['sunder', 'wound'], true)) {
                throw new InvalidArgumentException("Unit {$id}: a mark is sunder or wound.");
            }
            if ($kind !== 'normal' && ! is_string($unit['attack']['text'] ?? null)) {
                throw new InvalidArgumentException("Unit {$id}: an attack needs text.");
            }
        }
        foreach ($unit['traits'] ?? [] as $trait) {
            if (! isset($this->traits[$trait])) {
                throw new InvalidArgumentException("Unit {$id}: unknown trait {$trait}.");
            }
        }
        if (isset($unit['energy']) !== isset($unit['ability'])) {
            throw new InvalidArgumentException("Unit {$id}: energy and ability go together.");
        }
        if (isset($unit['energy'])) {
            foreach (['max', 'start', 'per_attack', 'per_hit', 'per_second'] as $key) {
                if (! is_int($unit['energy'][$key] ?? (in_array($key, ['per_hit', 'per_second'], true) ? 0 : null)) || ($unit['energy'][$key] ?? 0) < 0) {
                    throw new InvalidArgumentException("Unit {$id}: energy.{$key} must be a whole number.");
                }
            }
            foreach ($unit['ability']['effects'] ?? [] as $effect) {
                $type = $effect['type'] ?? null;
                if (! in_array($type, self::EFFECTS, true) || ! in_array($effect['to'] ?? null, self::TARGETS, true)) {
                    throw new InvalidArgumentException("Unit {$id}: bad ability effect.");
                }
                foreach (self::PARAMS[$type] as $param) {
                    if (! is_int($effect[$param] ?? null) || ($param !== 'amount' || $type !== 'energy') && $effect[$param] < 0) {
                        throw new InvalidArgumentException("Unit {$id}: {$type} needs a whole number {$param}.");
                    }
                }
                if ($type === 'summon' && (! is_string($effect['kind'] ?? null) || $effect['to'] !== 'self')) {
                    throw new InvalidArgumentException("Unit {$id}: a summon is by itself and names its kind.");
                }
                if (($effect['to'] === 'enemies_chain') && ! is_int($effect['jumps'] ?? null)) {
                    throw new InvalidArgumentException("Unit {$id}: a chain needs jumps.");
                }
                if (isset($effect['execute']) && (! is_int($effect['execute']['below'] ?? null) || ! is_int($effect['execute']['amount'] ?? null) || $type !== 'damage')) {
                    throw new InvalidArgumentException("Unit {$id}: execute is a damage option with below and amount.");
                }
            }
        }
        if (isset($unit['role']) && ! in_array($unit['role'], self::ROLES, true)) {
            throw new InvalidArgumentException("Unit {$id}: unknown role {$unit['role']}.");
        }
        if (isset($unit['passive'])) {
            $this->checkRules($unit['passive']['rules'] ?? [], "Unit {$id}");
            if (! is_string($unit['passive']['name'] ?? null) || ! is_string($unit['passive']['text'] ?? null)) {
                throw new InvalidArgumentException("Unit {$id}: a passive needs a name and text.");
            }
        }
        foreach ($unit['star_perks'] ?? [] as $star => $perk) {
            if (! in_array((int) $star, [2, 3], true)) {
                throw new InvalidArgumentException("Unit {$id}: star perks are for 2 and 3 stars.");
            }
            $this->checkRules($perk['rules'] ?? [], "Unit {$id}");
        }
        $this->units[$id] = $unit;
    }

    /** @param  array<string, mixed>  $rules */
    private function checkRules(array $rules, string $who): void
    {
        foreach ($rules as $rule => $amount) {
            if (! in_array($rule, self::RULES, true) || ! is_int($amount) || $amount < 0) {
                throw new InvalidArgumentException("{$who}: bad rule {$rule}.");
            }
        }
    }
}
