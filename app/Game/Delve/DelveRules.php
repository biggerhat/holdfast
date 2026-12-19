<?php

namespace App\Game\Delve;

use App\Game\Gauntlet\UnitRegistry;
use InvalidArgumentException;

/** The dungeon's numbers (`resources/game/delve.json`) and what is derived from them: a Champion's stats, an ability, a tree, a monster scaled for a floor. */
final class DelveRules
{
    private static ?self $default = null;

    /** @param array<string, mixed> $d */
    public function __construct(public array $d, private UnitRegistry $units) {}

    public static function default(): self
    {
        return self::$default ??= new self(
            json_decode((string) file_get_contents(dirname(__DIR__, 3).'/resources/game/delve.json'), true, 512, JSON_THROW_ON_ERROR),
            UnitRegistry::default(),
        );
    }

    /** The name players know a Champion by (`warden` is the Juggernaut), from the card game's components. */
    public function championName(string $id): string
    {
        static $names = null;
        $names ??= array_column(json_decode((string) file_get_contents(dirname(__DIR__, 3).'/resources/game/components.json'), true, flags: JSON_THROW_ON_ERROR)['champions'], 'name', 'id');

        return $names[$id] ?? ucfirst($id);
    }

    /** @return list<string> */
    public function championIds(): array
    {
        return array_keys($this->d['champions']);
    }

    /** @return array{hp: int, damage: int, range: int, attack_ticks: int, step_ticks: int, base: string} */
    public function champion(string $id): array
    {
        $c = $this->d['champions'][$id] ?? throw new InvalidArgumentException("Unknown Champion: {$id}");
        $k = $this->d['champion'];

        return [
            'hp' => (int) $c['hp'] * (int) $k['hp_x'],
            'damage' => (int) $c['attack'] * (int) $k['damage_x'],
            'range' => min((int) $k['range_cap'], (int) $c['range']),
            'attack_ticks' => (int) $k['attack_ticks'],
            'step_ticks' => (int) $k['step_ticks'][(string) $c['speed']],
            'base' => (string) $c['base'],
        ];
    }

    /** @return array<string, mixed> */
    public function ability(string $id): array
    {
        return $this->d['abilities'][$id] ?? throw new InvalidArgumentException("Unknown ability: {$id}");
    }

    /** The branches a Champion can spend points in: its own, then the shared one. @return list<array<string, mixed>> */
    public function tree(string $champion): array
    {
        return [...($this->d['trees'][$champion] ?? []), ...$this->d['shared']];
    }

    /** @return ?array<string, mixed> the node with its branch id */
    public function node(string $champion, string $id): ?array
    {
        foreach ($this->tree($champion) as $branch) {
            foreach ($branch['nodes'] as $n) {
                if ($n['id'] === $id) {
                    return [...$n, 'branch' => $branch['id']];
                }
            }
        }

        return null;
    }

    /** The Gauntlet units a floor may throw at the party. @return list<array<string, mixed>> */
    public function pool(int $floor): array
    {
        $tiers = [1];
        foreach ($this->d['monster']['tiers'] as $step) {
            if ($step['from'] <= $floor) {
                $tiers = $step['tiers'];
            }
        }

        return array_values(array_filter($this->units->units(), fn (array $u) => in_array($u['tier'], $tiers, true) && ($u['stats']['range'] ?? 1) <= $this->d['monster']['range_cap']));
    }

    /** @return array<string, mixed> a beast to lead a floor's last room */
    public function boss(int $floor): array
    {
        $beasts = array_values($this->units->beasts());

        return $beasts[($floor - 1) % count($beasts)];
    }

    /**
     * A Gauntlet unit as a dungeon monster: its Health and attack scaled down to this game's numbers and up for the floor. The tick counts
     * are the unit's own (the Gauntlet also runs ten ticks a second).
     *
     * @param  array<string, mixed>  $u
     * @return array{id: string, name: string, hp: int, damage: int, range: int, attack_ticks: int, move_ticks: int, boss: bool}
     */
    public function monster(array $u, int $floor, bool $boss = false): array
    {
        $m = $this->d['monster'];
        $hp = $u['stats']['hp'] / $m['hp_div'] * (1 + ($floor - 1) * $m['hp_floor_pct'] / 100) * ($boss ? $m['boss_hp_pct'] / 100 : 1);
        $damage = $u['stats']['attack'] / $m['damage_div'] * (1 + ($floor - 1) * $m['damage_floor_pct'] / 100);

        return [
            'id' => $u['id'], 'name' => $u['name'], 'hp' => max(1, (int) round($hp)), 'damage' => max((int) $m['min_damage'], (int) round($damage)),
            'range' => min((int) $m['range_cap'], (int) $u['stats']['range']), 'attack_ticks' => (int) $u['stats']['attack_interval'],
            'move_ticks' => (int) $u['stats']['move_interval'], 'boss' => $boss,
        ];
    }
}
