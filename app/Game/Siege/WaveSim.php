<?php

namespace App\Game\Siege;

use App\Game\Board\Terrain;
use App\Game\Hex\Hex;

/**
 * One wave, played out tick by tick (ten a second) with no randomness: the enemy walks the shortest way to the core,
 * the defenders shoot when they are ready, Mines go off under the first walker. What it returns is both the outcome and
 * the replay the page plays: each enemy's steps and end, and every shot.
 */
final class WaveSim
{
    public const MAX_TICKS = 6000;

    private const SLOW_TICKS = 20;

    /**
     * @param  array<string, true>  $blocked  tiles taken by structures and the Champion
     * @param  list<array{hex: string, damage: int, range: int, every: int, perk: ?string, champion: bool}>  $defenders
     * @param  array<string, int>  $mines  tile => damage
     * @param  list<array{id: int, unit: string, name: string, tier: int, hp: int, armor: int, move: int, lane: int, boss: bool, bounty: int}>  $enemies
     * @return array{leaked: int, lives_lost: int, bounty: int, kills: int, reaped: int, ticks: int, enemies: list<array<string, mixed>>, shots: list<array{0: int, 1: string, 2: int, 3: int}>, mines: list<array{0: int, 1: string, 2: int}>}
     */
    public static function run(SiegeMap $map, array $blocked, array $defenders, array $mines, array $enemies, int $spawnEvery, int $reapedBefore = 0): array
    {
        $dist = $map->distances($blocked);
        $spawns = $map->spawns();
        $core = SiegeMap::core()->key();
        $live = [];   // id => state
        $slowUntil = [];   // id => tick
        $out = [];
        $shots = [];
        $blasts = [];
        $armed = $mines;
        $cool = array_fill(0, count($defenders), 0);
        $kills = $bounty = $leaked = $livesLost = 0;
        $reaped = $reapedBefore;
        $championKills = 0;
        $pending = $enemies;
        $t = 0;
        for (; $t < self::MAX_TICKS && ($pending !== [] || $live !== []); $t++) {
            // arrivals
            while ($pending !== [] && $pending[0]['id'] * $spawnEvery <= $t) {
                $e = array_shift($pending);
                $at = $spawns[$e['lane']];
                $live[$e['id']] = ['e' => $e, 'hex' => $at, 'hp' => $e['hp'], 'ready' => $t + $e['move']];
                $out[$e['id']] = ['id' => $e['id'], 'unit' => $e['unit'], 'name' => $e['name'], 'tier' => $e['tier'], 'boss' => $e['boss'], 'hp' => $e['hp'], 'steps' => [[$t, $at->key()]], 'end' => null];
            }
            // walking
            foreach ($live as $id => &$s) {
                if ($t < $s['ready']) {
                    continue;
                }
                $next = $map->next($s['hex'], $dist);
                if ($next === null) {
                    $s['ready'] = $t + $s['e']['move'];

                    continue;
                }
                $s['hex'] = $next;
                $out[$id]['steps'][] = [$t, $next->key()];
                if ($next->key() === $core) {
                    $leaked++;
                    $livesLost += SiegeRules::leakCost($s['e']['tier'], $s['e']['boss']);
                    $out[$id]['end'] = [$t, 'leaked'];
                    unset($live[$id]);

                    continue;
                }
                if (isset($armed[$next->key()])) {
                    $blasts[] = [$t, $next->key(), $id];
                    $s['hp'] -= self::armored($armed[$next->key()], $s['e']['armor']);
                    unset($armed[$next->key()]);
                }
                $step = $s['e']['move'] * $map->stepCost($next) * (($slowUntil[$id] ?? 0) > $t ? 2 : 1);
                $s['ready'] = $t + $step;
            }
            unset($s);
            // shooting
            foreach ($defenders as $i => $d) {
                if ($cool[$i] > $t) {
                    continue;
                }
                $from = Hex::fromKey($d['hex']);
                $inRange = array_filter($live, fn (array $s) => $s['hp'] > 0 && $s['hex']->distanceTo($from) <= $d['range']);
                if ($inRange === []) {
                    continue;
                }
                uasort($inRange, fn (array $a, array $b) => [$dist[$a['hex']->key()] ?? 0, $a['hp'], $a['e']['id']] <=> [$dist[$b['hex']->key()] ?? 0, $b['hp'], $b['e']['id']]);
                $ids = array_keys($inRange);
                $hits = match ($d['perk']) {
                    'splash' => array_map(fn (int $id) => [$id, 100], $ids),
                    'volley' => array_map(fn (int $id) => [$id, 100], array_slice($ids, 0, 3)),
                    'chain' => [[$ids[0], 100], ...array_slice(array_map(fn (int $id) => [$id, 50], array_values(array_filter($ids, fn (int $id) => $id !== $ids[0] && $live[$id]['hex']->distanceTo($live[$ids[0]]['hex']) <= 1))), 0, 1)],
                    default => [[$ids[0], 100]],
                };
                foreach ($hits as [$id, $pct]) {
                    $s = &$live[$id];
                    $amount = intdiv($d['damage'] * $pct, 100);
                    if ($d['perk'] === 'roots' && $map->board->terrainAt($s['hex']) === Terrain::Forest) {
                        $amount *= 3;
                    }
                    $s['hp'] -= self::armored($amount, $s['e']['armor']);
                    if ($d['perk'] === 'slow') {
                        $slowUntil[$id] = $t + self::SLOW_TICKS;
                    }
                    $shots[] = [$t, $d['hex'], $id, max(0, $s['hp'])];
                    if ($s['hp'] <= 0 && $d['champion']) {
                        $championKills++;
                    }
                    unset($s);
                }
                $cool[$i] = $t + $d['every'];
            }
            // the fallen
            foreach ($live as $id => $s) {
                if ($s['hp'] <= 0) {
                    $kills++;
                    $bounty += $s['e']['bounty'];
                    $out[$id]['end'] = [$t, 'killed'];
                    unset($live[$id]);
                }
            }
        }
        foreach ($live as $id => $s) {   // still walking when time ran out: as good as through
            $leaked++;
            $livesLost += SiegeRules::leakCost($s['e']['tier'], $s['e']['boss']);
            $out[$id]['end'] = [$t, 'leaked'];
        }
        $reap = 0;
        foreach ($defenders as $d) {
            if ($d['champion'] && $d['perk'] === 'reap') {
                $reaped += $championKills;
                $reap = 1;
            }
        }

        return [
            'leaked' => $leaked, 'lives_lost' => $livesLost, 'bounty' => $bounty, 'kills' => $kills, 'reaped' => $reap ? $reaped : $reapedBefore, 'ticks' => $t,
            'enemies' => array_values($out), 'shots' => $shots, 'mines' => $blasts,
        ];
    }

    private static function armored(int $amount, int $armor): int
    {
        return $armor > 0 ? intdiv($amount * 100, 100 + $armor) : $amount;
    }
}
