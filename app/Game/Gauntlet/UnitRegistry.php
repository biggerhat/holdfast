<?php

namespace App\Game\Gauntlet;

use InvalidArgumentException;

/** The auto-battler's units and traits, read from `resources/game/gauntlet/*.json` and checked as they load. */
final class UnitRegistry
{
    public const EFFECTS = ['damage', 'heal', 'ward', 'push', 'pull'];

    public const TARGETS = ['target', 'self', 'ally_lowest', 'all_allies', 'enemies_near_target'];

    public const BUFFS = ['hp_pct', 'attack_pct', 'attack_speed_pct'];

    private static ?self $default = null;

    /** @var array<string, array<string, mixed>> */
    private array $units = [];

    /** @var array<string, array<string, mixed>> */
    private array $traits = [];

    /**
     * @param  list<array<string, mixed>>  $units
     * @param  list<array<string, mixed>>  $traits
     */
    private function __construct(array $units, array $traits)
    {
        foreach ($traits as $trait) {
            $this->addTrait($trait);
        }
        foreach ($units as $unit) {
            $this->addUnit($unit);
        }
    }

    public static function default(): self
    {
        $dir = dirname(__DIR__, 3).'/resources/game/gauntlet';

        return self::$default ??= new self(
            json_decode((string) file_get_contents($dir.'/units.json'), true, 512, JSON_THROW_ON_ERROR),
            json_decode((string) file_get_contents($dir.'/traits.json'), true, 512, JSON_THROW_ON_ERROR),
        );
    }

    /**
     * @param  list<array<string, mixed>>  $units
     * @param  list<array<string, mixed>>  $traits
     */
    public static function fromArray(array $units, array $traits): self
    {
        return new self($units, $traits);
    }

    /** @return array<string, mixed> */
    public function unit(string $id): array
    {
        return $this->units[$id] ?? throw new InvalidArgumentException("Unknown unit: {$id}");
    }

    /** @return array<string, array<string, mixed>> */
    public function units(): array
    {
        return $this->units;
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
        if (! in_array($trait['kind'] ?? null, ['theme', 'role'], true)) {
            throw new InvalidArgumentException("Trait {$id}: kind must be theme or role.");
        }
        $last = 0;
        foreach ($trait['tiers'] ?? [] as $tier) {
            if (! is_int($tier['count'] ?? null) || $tier['count'] <= $last) {
                throw new InvalidArgumentException("Trait {$id}: tier counts must rise.");
            }
            $last = $tier['count'];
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
        if (isset($this->units[$id])) {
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
        foreach ($unit['traits'] ?? [] as $trait) {
            if (! isset($this->traits[$trait])) {
                throw new InvalidArgumentException("Unit {$id}: unknown trait {$trait}.");
            }
        }
        if (isset($unit['mana']) !== isset($unit['ability'])) {
            throw new InvalidArgumentException("Unit {$id}: mana and ability go together.");
        }
        if (isset($unit['mana'])) {
            foreach (['max', 'start', 'per_attack'] as $key) {
                if (! is_int($unit['mana'][$key] ?? null) || $unit['mana'][$key] < 0) {
                    throw new InvalidArgumentException("Unit {$id}: mana.{$key} must be a whole number.");
                }
            }
            foreach ($unit['ability']['effects'] ?? [] as $effect) {
                if (! in_array($effect['type'] ?? null, self::EFFECTS, true) || ! in_array($effect['to'] ?? null, self::TARGETS, true) || ! is_int($effect['amount'] ?? null)) {
                    throw new InvalidArgumentException("Unit {$id}: bad ability effect.");
                }
            }
        }
        $this->units[$id] = $unit;
    }
}
