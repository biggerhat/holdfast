<?php

namespace App\Game\Siege;

use App\Game\Board\Board;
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
     * @param  list<array{hex: string, damage: int, range: int, every: int, perk: ?string, champion: bool, target?: string, ability?: ?array<string, mixed>}>  $defenders
     * @param  array<string, int>  $mines  tile => damage
     * @param  list<array{id: int, unit: string, name: string, tier: int, hp: int, armor: int, move: int, lane: int, boss: bool, bounty: int, kind?: string, perk?: ?string}>  $enemies
     * @param  array<string, true>  $barricades  the barricades, as edge keys (`Board::edgeKey`): what a siege unit can break down
     * @param  array{break_ticks?: int, heal_every?: int, heal_pct?: int, rally_pct?: int}  $tuning
     * @param  ?array<string, mixed>  $ability  the Champion's ability, armed for this wave: it fires once, the first time `min` enemies (or a boss) are within its radius
     * @return array{leaked: int, lives_lost: int, bounty: int, kills: int, reaped: int, ticks: int, enemies: list<array<string, mixed>>, shots: list<array{0: int, 1: string, 2: int, 3: int}>, mines: list<array{0: int, 1: string, 2: int}>, broken: list<array{0: int, 1: string, 2: int}>, heals: list<array{0: int, 1: int, 2: int}>, wrecked: list<string>, ability: ?array{0: int, 1: string, 2: int, 3: string}, abilities: list<array{0: int, 1: string, 2: int, 3: string}>, credit: array<string, int>}
     */
    public static function run(SiegeMap $map, array $blocked, array $defenders, array $mines, array $enemies, int $spawnEvery, int $reapedBefore = 0, array $barricades = [], array $tuning = [], ?array $ability = null): array
    {
        $breakTicks = (int) ($tuning['break_ticks'] ?? 20);
        $healEvery = (int) ($tuning['heal_every'] ?? 20);
        $healPct = (int) ($tuning['heal_pct'] ?? 12);
        $rallyPct = (int) ($tuning['rally_pct'] ?? 30);
        // three ways in: fliers ignore every structure (walls and Mountains still bound them), siege units go through barricades
        // (they stop and break one down first), everything else walks the shortest open way
        $standing = $barricades;
        $broken = [];
        $heals = [];
        $dists = function () use ($map, $blocked, &$standing): array {
            return [
                'walk' => $map->distances($blocked, $standing),
                'fly' => $map->distances([]),
                'break' => $map->distances($blocked),
                'leap' => $map->distances($blocked),   // skirmishers vault barricades: only the towers in the way count
            ];
        };
        $paths = $dists();
        $dist = $paths['walk'];
        $spawns = $map->spawns();
        $core = SiegeMap::core()->key();
        $live = [];   // id => state
        $slowUntil = [];   // id => tick
        $frozenUntil = [];   // id => tick
        $frenzyUntil = [];   // Champion tile => tick
        $frenzy = [];   // Champion tile => the rate it shoots at
        $abilityUsed = [];   // Champion tile => [tick, name, radius, tile]
        $out = [];
        $shots = [];
        $blasts = [];
        $armed = $mines;
        $cool = array_fill(0, count($defenders), 0);
        $kills = $bounty = $leaked = $livesLost = 0;
        $reaped = $reapedBefore;
        $championKills = 0;
        $credit = [];   // shooter tile => the damage it dealt (what armour let through)
        $pending = $enemies;
        $t = 0;
        for (; $t < self::MAX_TICKS && ($pending !== [] || $live !== []); $t++) {
            // arrivals
            while ($pending !== [] && $pending[0]['id'] * $spawnEvery <= $t) {
                $e = array_shift($pending);
                $at = $spawns[$e['lane']];
                $live[$e['id']] = ['e' => $e, 'hex' => $at, 'hp' => $e['hp'], 'ready' => $t + $e['move'], 'smash' => null];
                $out[$e['id']] = ['id' => $e['id'], 'unit' => $e['unit'], 'name' => $e['name'], 'tier' => $e['tier'], 'boss' => $e['boss'], 'hp' => $e['hp'], 'steps' => [[$t, $at->key()]], 'end' => null, 'kind' => $e['kind'] ?? 'walk', 'perk' => $e['perk'] ?? null];
            }
            // a Champion's ability, armed: it goes off the first time enough enemies are within its radius (each Champion has its own)
            foreach ($defenders as $d) {
                $ab = $d['ability'] ?? ($d['champion'] ? $ability : null);
                if ($ab === null || ! $d['champion'] || isset($abilityUsed[$d['hex']])) {
                    continue;
                }
                $from = Hex::fromKey($d['hex']);
                $near = array_filter($live, fn (array $s) => $s['hp'] > 0 && $s['hex']->distanceTo($from) <= $ab['radius']);
                if (count($near) < (int) $ab['min'] && ! array_filter($near, fn (array $s) => $s['e']['boss'])) {
                    continue;
                }
                $targets = $near;
                if ($ab['kind'] === 'snipe') {
                    uasort($near, fn (array $a, array $b) => [$b['hp'], $a['e']['id']] <=> [$a['hp'], $b['e']['id']]);
                    $targets = array_slice($near, 0, 1, true);
                }
                foreach ($targets as $id => $_) {
                    $s = &$live[$id];
                    if (($ab['amount'] ?? 0) > 0) {
                        $s['hp'] -= self::armored((int) $ab['amount'], $s['e']['armor']);
                        $shots[] = [$t, $d['hex'], $id, max(0, $s['hp'])];
                        if ($s['hp'] <= 0) {
                            $championKills += (int) ($ab['reap_x'] ?? 1);
                        }
                    }
                    if ($ab['kind'] === 'freeze') {
                        $frozenUntil[$id] = $t + (int) $ab['ticks'];
                    }
                    unset($s);
                }
                if ($ab['kind'] === 'frenzy') {
                    $frenzyUntil[$d['hex']] = $t + (int) $ab['ticks'];
                    $frenzy[$d['hex']] = max(1, (int) $ab['factor']);
                }
                $abilityUsed[$d['hex']] = [$t, (string) $ab['name'], (int) $ab['radius'], $d['hex']];
            }
            // walking
            foreach ($live as $id => &$s) {
                if (($frozenUntil[$id] ?? 0) > $t) {
                    $s['ready'] = max($s['ready'], $frozenUntil[$id]);

                    continue;
                }
                if ($t < $s['ready']) {
                    continue;
                }
                $kind = $s['e']['kind'] ?? 'walk';
                $next = $map->next($s['hex'], $paths[$kind], $kind === 'walk' ? $standing : []);   // fliers, breakers and leapers see no barricade here
                if ($next === null) {
                    $s['ready'] = $t + $s['e']['move'];

                    continue;
                }
                $edge = Board::edgeKey($s['hex'], $next);
                if ($kind === 'break' && isset($standing[$edge])) {
                    // a barricade in the way: hammer at it, then it is gone for everyone (and the way is shorter)
                    $s['smash'] ??= $t + $breakTicks;
                    if ($t < $s['smash']) {
                        $s['ready'] = $t + 1;

                        continue;
                    }
                    unset($standing[$edge]);
                    $broken[] = [$t, $edge, $id];
                    $paths = $dists();
                    $dist = $paths['walk'];
                    $s['smash'] = null;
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
                // a Standard Bearer's neighbours walk faster
                foreach ($live as $oid => $o) {
                    if ($oid !== $id && ($o['e']['perk'] ?? null) === 'rally' && $o['hex']->distanceTo($next) <= 2) {
                        $step = max(1, intdiv($step * (100 - $rallyPct), 100));
                        break;
                    }
                }
                $s['ready'] = $t + $step;
            }
            unset($s);
            // mending: a Field Medic heals everyone near it every so often
            foreach ($live as $id => $m) {
                if (($m['e']['perk'] ?? null) !== 'heal' || $healEvery <= 0 || ($t + $id) % $healEvery !== 0 || $m['hp'] <= 0) {
                    continue;
                }
                foreach ($live as $oid => &$o) {
                    if ($oid !== $id && $o['hp'] > 0 && $o['hp'] < $o['e']['hp'] && $o['hex']->distanceTo($m['hex']) <= 2) {
                        $o['hp'] = min($o['e']['hp'], $o['hp'] + intdiv($o['e']['hp'] * $healPct, 100));
                        $heals[] = [$t, $oid, $o['hp']];
                    }
                }
                unset($o);
            }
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
                // who it shoots: by default the one nearest the core; a tower can be set to the farthest, the toughest, the frailest or fliers first
                $mode = $d['target'] ?? 'first';
                $order = fn (array $s): array => match ($mode) {
                    'last' => [-($dist[$s['hex']->key()] ?? 0), $s['hp'], $s['e']['id']],
                    'strongest' => [-$s['hp'], $dist[$s['hex']->key()] ?? 0, $s['e']['id']],
                    'weakest' => [$s['hp'], $dist[$s['hex']->key()] ?? 0, $s['e']['id']],
                    'flyers' => [($s['e']['kind'] ?? 'walk') === 'fly' ? 0 : 1, $dist[$s['hex']->key()] ?? 0, $s['hp'], $s['e']['id']],
                    default => [$dist[$s['hex']->key()] ?? 0, $s['hp'], $s['e']['id']],
                };
                uasort($inRange, fn (array $a, array $b) => $order($a) <=> $order($b));
                $ids = array_keys($inRange);
                $hits = match ($d['perk']) {
                    'splash' => array_map(fn (int $id) => [$id, 100], $ids),
                    'volley' => array_map(fn (int $id) => [$id, 100], array_slice($ids, 0, 3)),
                    'blast' => array_map(fn (int $id) => [$id, 100], array_values(array_filter($ids, fn (int $id) => $live[$id]['hex']->distanceTo($live[$ids[0]]['hex']) <= 1))),
                    'chain' => [[$ids[0], 100], ...array_slice(array_map(fn (int $id) => [$id, 50], array_values(array_filter($ids, fn (int $id) => $id !== $ids[0] && $live[$id]['hex']->distanceTo($live[$ids[0]]['hex']) <= 1))), 0, 1)],
                    default => [[$ids[0], 100]],
                };
                foreach ($hits as [$id, $pct]) {
                    $s = &$live[$id];
                    $amount = intdiv($d['damage'] * $pct, 100);
                    if ($d['perk'] === 'roots' && $map->board->terrainAt($s['hex']) === Terrain::Forest) {
                        $amount *= 3;
                    }
                    $dealt = self::armored($amount, $s['e']['armor']);
                    $credit[$d['hex']] = ($credit[$d['hex']] ?? 0) + min(max(0, $s['hp']), $dealt);
                    $s['hp'] -= $dealt;
                    if ($d['perk'] === 'slow') {
                        $slowUntil[$id] = $t + self::SLOW_TICKS;
                    }
                    $shots[] = [$t, $d['hex'], $id, max(0, $s['hp'])];
                    if ($s['hp'] <= 0 && ($d['champion'] || $d['perk'] === 'reap')) {
                        $championKills++;
                    }
                    unset($s);
                }
                $cool[$i] = $t + ($d['champion'] && ($frenzyUntil[$d['hex']] ?? 0) > $t ? max(1, intdiv($d['every'], $frenzy[$d['hex']])) : $d['every']);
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
            if ($d['perk'] === 'reap') {
                $reaped += $championKills;
                $reap = 1;
            }
        }

        return [
            'leaked' => $leaked, 'lives_lost' => $livesLost, 'bounty' => $bounty, 'kills' => $kills, 'reaped' => $reap ? $reaped : $reapedBefore, 'ticks' => $t,
            'enemies' => array_values($out), 'shots' => $shots, 'mines' => $blasts, 'broken' => $broken, 'heals' => $heals, 'wrecked' => array_keys(array_diff_key($barricades, $standing)), 'ability' => $abilityUsed === [] ? null : array_values($abilityUsed)[0], 'abilities' => array_values($abilityUsed), 'credit' => $credit,
        ];
    }

    private static function armored(int $amount, int $armor): int
    {
        return $armor > 0 ? intdiv($amount * 100, 100 + $armor) : $amount;
    }
}
