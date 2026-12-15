<?php

namespace App\Game\Siege;

use App\Game\Hex\Hex;

/**
 * How the enemy reads the board. Walls and towers are not a wall of "no": they are a price, paid in time. A tile with a
 * structure on it, or a barricade on an edge, costs a walker `(health / its damage a tick) / its move time * wallWeight`
 * steps, and a tile under fire costs `dangerWeight` times the share of its health the towers would take off it crossing.
 * Each way of fighting weighs the two differently (`siege.json` `pathing.archetypes`): rams ignore danger and go for the
 * walls, infantry mix, fast skirmishers soak the fire and run the open way. Fliers ignore every structure.
 *
 * One flow field is built per archetype (plus a "frustrated" copy), and again only when the map changes: a structure falls,
 * or a wall is worn down far enough to change its price.
 */
final class Pathing
{
    /** The archetype each enemy kind follows. */
    public const ARCHETYPE = ['walk' => 'infantry', 'break' => 'ram', 'leap' => 'fast'];

    /** The three ways of reading the board; the support kinds (ladder, tunnel, artillery) walk as infantry. */
    public static function base(string $kind): string
    {
        return in_array($kind, ['break', 'leap'], true) ? $kind : 'walk';
    }

    /**
     * Where a Tunneler comes up: the open tile beside the most structures (never a structure, a wall or the keep itself).
     *
     * @param  list<string|int>  $structures  the tiles with something on them
     * @param  array<string, true>  $hard  tiles nobody can stand on
     */
    public static function emerge(SiegeMap $map, array $structures, array $hard): ?Hex
    {
        $taken = array_fill_keys(array_map('strval', $structures), true);
        $best = null;
        $bestN = 0;
        foreach ($map->board->grid->cells() as $hex) {
            $k = $hex->key();
            if (isset($taken[$k]) || isset($hard[$k]) || ! $map->buildable($hex) || $hex->distanceTo(SiegeMap::core()) < 2) {
                continue;
            }
            $n = count(array_filter($hex->neighbors(), fn (Hex $x) => isset($taken[$x->key()])));
            if ($n > $bestN || ($n === $bestN && $best !== null && strcmp($k, $best->key()) < 0)) {
                [$best, $bestN] = [$hex, $n];
            }
        }

        return $best;
    }

    /**
     * The tile the most structures stand beside (itself included) that an artillery piece on `$from` could get in range of: its aim.
     *
     * @param  list<string|int>  $tiles
     */
    public static function cluster(array $tiles, Hex $from, int $range): ?string
    {
        $best = null;
        $bestN = 0;
        foreach ($tiles as $k) {
            $k = (string) $k;
            $h = Hex::fromKey($k);
            $n = count(array_filter($tiles, fn ($o) => Hex::fromKey((string) $o)->distanceTo($h) <= 1));
            if ($n > $bestN || ($n === $bestN && $best !== null && $h->distanceTo($from) < Hex::fromKey($best)->distanceTo($from))) {
                [$best, $bestN] = [$k, $n];
            }
        }

        return $best;
    }

    /**
     * @param  array<string, mixed>  $cfg  `siege.json` `pathing`
     * @return array<string, mixed> the weights of an archetype, with its "frustrated" variant if asked
     */
    public static function weights(array $cfg, string $kind, bool $frustrated = false): array
    {
        $w = $cfg['archetypes'][self::ARCHETYPE[$kind] ?? 'infantry'] ?? ['wall' => 1.0, 'danger' => 1.0];
        if ($frustrated) {
            $w['wall'] = (float) $w['wall'] * (float) ($cfg['frustrated_wall_pct'] ?? 50) / 100;
        }

        return $w;
    }

    /** How much of its danger cost an enemy reads, by wave: the early waves walk into the fire, the later ones read it. */
    public static function dangerAwareness(array $cfg, int $wave): float
    {
        $from = (int) ($cfg['danger_from_wave'] ?? 4);
        $ramp = max(1, (int) ($cfg['danger_ramp_waves'] ?? 8));

        return max(0.0, min(1.0, ($wave - $from + 1) / $ramp));
    }

    /**
     * What a kind of enemy is like in this wave: its damage a tick against structures, its move time and its health.
     *
     * @param  list<array<string, mixed>>  $enemies
     * @return array<string, array{dps: float, move: float, hp: float}>
     */
    public static function profiles(array $enemies, array $cfg): array
    {
        $d = $cfg['defaults'] ?? ['hit' => 40, 'hit_every' => 10, 'move' => 14, 'hp' => 300];
        $by = [];
        foreach ($enemies as $e) {
            $by[$e['kind'] ?? 'walk'][] = $e;
        }
        $out = [];
        foreach (['walk', 'break', 'leap'] as $kind) {
            $list = $by[$kind] ?? [];
            $n = max(1, count($list));
            $out[$kind] = [
                'dps' => $list === [] ? (float) $d['hit'] / max(1, (int) $d['hit_every']) : array_sum(array_map(fn (array $e) => (int) ($e['hit'] ?? $d['hit']) / max(1, (int) ($e['hit_every'] ?? $d['hit_every'])), $list)) / $n,
                'move' => $list === [] ? (float) $d['move'] : array_sum(array_column($list, 'move')) / $n,
                'hp' => $list === [] ? (float) $d['hp'] : array_sum(array_column($list, 'hp')) / $n,
            ];
        }

        return $out;
    }

    /**
     * The shooters' damage a tick on each tile they cover.
     *
     * @param  list<array{hex: string, damage: int, range: int, every: int, perk: ?string, champion: bool}>  $defenders
     * @return array<string, float>
     */
    public static function fire(SiegeMap $map, array $defenders): array
    {
        $out = [];
        foreach ($defenders as $d) {
            if (($d['perk'] ?? null) === 'oil') {
                continue;   // oil only burns what is breaking a wall: it is no reason to walk another way
            }
            $from = Hex::fromKey($d['hex']);
            $dps = $d['damage'] / max(1, $d['every']);
            foreach ($map->board->grid->cells() as $hex) {
                if ($hex->distanceTo($from) <= $d['range']) {
                    $out[$hex->key()] = ($out[$hex->key()] ?? 0) + $dps;
                }
            }
        }

        return $out;
    }

    /**
     * One flow field for one kind of enemy.
     *
     * @param  array<string, true>  $blocked  tiles nobody can ever cross
     * @param  array<string, int>  $structs  tile => the health standing there (a structure, or the Champion)
     * @param  array<string, int>  $walls  edge => the health of the barricade standing there
     * @param  array<string, float>  $fire  tile => damage a tick the towers cover it with
     * @param  array<string, mixed>  $rubble  the tiles that are slow to cross (rubble, a moat)
     * @param  array<string, int>  $deaths  tile => how many enemies fell there (the enemy steers away from graveyards)
     * @param  array{dps: float, move: float, hp: float}  $profile
     * @return array{dist: array<string, float|int>, extra: array{tiles: array<string, float>, edges: array<string, float>, tile_steps: array<string, float>}}
     */
    public static function field(SiegeMap $map, array $cfg, string $kind, bool $frustrated, int $wave, array $blocked, array $structs, array $walls, array $fire, array $rubble, array $deaths, array $profile): array
    {
        $w = self::weights($cfg, $kind, $frustrated);
        $aware = self::dangerAwareness($cfg, $wave);
        $perStep = max(1.0, $profile['move']);
        $dps = max(0.01, $profile['dps']);
        $extra = ['tiles' => [], 'edges' => [], 'tile_steps' => []];
        foreach ($structs as $key => $hp) {
            $extra['tiles'][$key] = ($hp / $dps) / $perStep * (float) $w['wall'];
        }
        foreach ($walls as $key => $hp) {
            $extra['edges'][$key] = ($hp / $dps) / $perStep * (float) $w['wall'];
        }
        $dangerScale = (float) ($cfg['danger_scale'] ?? 6);
        foreach ($fire as $key => $f) {
            // the share of its health this tile's fire takes off a walker crossing it, in steps
            $extra['tile_steps'][$key] = ($extra['tile_steps'][$key] ?? 0) + (float) $w['danger'] * $aware * $dangerScale * ($f * $perStep / max(1.0, $profile['hp']));
        }
        foreach ($rubble as $key => $_) {
            $extra['tile_steps'][$key] = ($extra['tile_steps'][$key] ?? 0) + (float) ($cfg['rubble_steps'] ?? 1);
        }
        $deathWeight = (float) ($cfg['death_weight'] ?? 0) * $aware;
        if ($deaths !== [] && $deathWeight > 0) {
            $top = max($deaths);
            foreach ($deaths as $key => $n) {
                $extra['tile_steps'][$key] = ($extra['tile_steps'][$key] ?? 0) + $deathWeight * $n / max(1, $top) * (float) ($cfg['death_steps'] ?? 3);
            }
        }

        return ['dist' => $map->distances($blocked, [], $extra), 'extra' => $extra];
    }
}
