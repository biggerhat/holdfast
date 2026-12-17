<?php

namespace App\Game\Siege;

use App\Game\GameData;

/** Siege's numbers (`resources/game/siege.json`): read from here, never copied into a page. */
final class SiegeRules
{
    private static ?self $default = null;

    /** @param  array<string, mixed>  $d */
    private function __construct(public readonly array $d) {}

    public static function default(): self
    {
        return self::$default ??= new self(GameData::read('siege'));
    }

    /** The same rules with some numbers changed (for tuning and tests). @param  array<string, mixed>  $changes */
    public function with(array $changes): self
    {
        return new self(array_replace_recursive($this->d, $changes));
    }

    public function radius(): int
    {
        return (int) $this->d['radius'];
    }

    /** The board's radius for a siege of this many defenders: the table in `coop.radius`, by seats (the last entry holds for more). */
    public function radiusFor(int $defenders): int
    {
        $table = $this->d['coop']['radius'] ?? [];

        return (int) ($table[$defenders] ?? ($table === [] ? $this->radius() : end($table)));
    }

    public function waves(): int
    {
        return (int) $this->d['waves'];
    }

    /** @return array<string, mixed> */
    public function structure(string $kind): array
    {
        return $this->d['structures'][$kind] ?? throw new \InvalidArgumentException("No structure {$kind}.");
    }

    /** @return array<string, mixed> one level of a structure, counted from 1 */
    public function level(string $kind, int $level): array
    {
        return $this->structure($kind)['levels'][$level - 1] ?? throw new \InvalidArgumentException("{$kind} has no level {$level}.");
    }

    public function maxLevel(string $kind): int
    {
        return count($this->structure($kind)['levels']);
    }

    /** @return array{damage: int, range: int, every: int, perk: ?string, text: string, ability: array{name: string, kind: string, radius: int, min: int, cooldown: int, text: string}} */
    public function champion(string $id): array
    {
        return $this->d['champions'][$id] ?? throw new \InvalidArgumentException("No Siege Champion {$id}.");
    }

    /** @return list<string> */
    public function championIds(): array
    {
        return array_keys($this->d['champions']);
    }

    /** Lives a leaked enemy costs. */
    public static function leakCost(int $tier, bool $boss): int
    {
        return $boss ? 5 : ($tier >= 3 ? 2 : 1);
    }
}
