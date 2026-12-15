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
     * @param  list<array<string, mixed>>  $enemies  `id`, `unit`, `name`, `tier`, `hp`, `armor`, `move`, `lane`, `boss`, `bounty`, and `kind`, `perk`, `hit`, `hit_every`, `shell` if they have them
     * @param  array<string, true>  $barricades  the barricades, as edge keys (`Board::edgeKey`): what a siege unit can break down
     * @param  array<string, mixed>  $tuning  `siege.json`: `break_ticks`, `heal_every`, `heal_pct`, `rally_pct` and, for the costed way of walking, `pathing`
     * @param  ?array<string, mixed>  $ability  the Champion's ability, armed for this wave: it fires once, the first time `min` enemies (or a boss) are within its radius
     * @param  array{structs?: array<string, int>, walls?: array<string, int>, max?: array<string, int>, rubble?: array<string, int>, moat?: list<string>, deaths?: array<string, int>, wave?: int}  $world  with `tuning['pathing']`, the costed way: the Health of every structure and barricade (`structs` by tile, `walls` by edge, `max` the full Health of each), what the enemy has to walk through, and what it has learned about where it died
     * @return array{leaked: int, lives_lost: int, bounty: int, kills: int, reaped: int, ticks: int, enemies: list<array<string, mixed>>, shots: list<array{0: int, 1: string, 2: int, 3: int}>, mines: list<array{0: int, 1: string, 2: int}>, broken: list<array{0: int, 1: string, 2: int}>, heals: list<array{0: int, 1: int, 2: int}>, wrecked: list<string>, ability: ?array{0: int, 1: string, 2: int, 3: string}, abilities: list<array{0: int, 1: string, 2: int, 3: string}>, credit: array<string, int>, smashes: list<array{int, int, string, int}>, bridges: list<array{int, string, int}>, shells: list<array{int, int, string}>, emerge: ?string, breaches: list<array{int, string, string, int}>, destroyed: list<array{int, string, string}>, wear: array{structs: array<string, int>, walls: array<string, int>}, deaths: array<string, int>}
     */
    public static function run(SiegeMap $map, array $blocked, array $defenders, array $mines, array $enemies, int $spawnEvery, int $reapedBefore = 0, array $barricades = [], array $tuning = [], ?array $ability = null, array $world = []): array
    {
        $breakTicks = (int) ($tuning['break_ticks'] ?? 20);
        $healEvery = (int) ($tuning['heal_every'] ?? 20);
        $healPct = (int) ($tuning['heal_pct'] ?? 12);
        $rallyPct = (int) ($tuning['rally_pct'] ?? 30);
        $cfg = $tuning['pathing'] ?? null;
        $costed = $cfg !== null;
        // three ways in: fliers ignore every structure (walls and Mountains still bound them), siege units go through barricades
        // (they stop and break one down first), everything else walks the shortest open way. With `pathing` set (the real game)
        // every walker prices a wall or tower in time instead (`Pathing`), and attacks what stands on its cheapest way.
        $standing = $barricades;
        $broken = [];
        $heals = [];
        $sHp = $costed ? ($world['structs'] ?? []) : [];   // tile => Health left
        $wHp = $costed ? ($world['walls'] ?? []) : [];   // edge => Health left
        $maxHp = $world['max'] ?? [];
        $hard = $costed ? array_diff_key($blocked, $sHp) : $blocked;
        $slowTiles = array_fill_keys([...array_keys($world['rubble'] ?? []), ...($world['moat'] ?? [])], true);
        $deathsMap = $world['deaths'] ?? [];
        $waveNo = (int) ($world['wave'] ?? 1);
        $profiles = Pathing::profiles($enemies, $cfg ?? []);
        $fields = [];   // "kind:frustrated" => a flow field, rebuilt when the map changes
        $fire = [];
        $bucket = [];
        $struck = [];   // key => true once it has been hit this wave
        $smashes = [];
        $breaches = [];
        $destroyed = [];
        $bridges = [];
        $shells = [];
        $deathsNow = [];
        $lastHit = [];   // enemy id => [tower tile, tick]
        $invalidate = function () use (&$fields, &$fire, $map, &$defenders, &$sHp, $costed): void {
            $fields = [];
            if ($costed) {
                $alive = array_values(array_filter($defenders, fn (array $d) => $d['champion'] || isset($sHp[$d['hex']])));
                $fire = Pathing::fire($map, $alive);
            }
        };
        $invalidate();
        /** @var array<string, int> $bridged edge => the tick until which a docked Siege Tower lets everyone across */
        $bridged = [];
        /** @var array<int, array<string, mixed>> $live id => state */
        $live = [];
        $t = 0;
        // damage to a wall or tower: the first blow on each is the breach, and what falls is gone (and the way is shorter)
        $hurt = function (string $key, string $type, int $amount, int $id) use (&$sHp, &$wHp, &$maxHp, &$bucket, &$struck, &$breaches, &$smashes, &$destroyed, &$broken, &$standing, &$live, &$t, $invalidate): void {
            $left = ($type === 'edge' ? $wHp[$key] : $sHp[$key]) - $amount;
            if (! isset($struck[$key])) {
                $struck[$key] = true;
                $breaches[] = [$t, $key, $type, $id];
            }
            $smashes[] = [$t, $id, $key, max(0, $left)];
            if ($type === 'edge') {
                $wHp[$key] = $left;
            } else {
                $sHp[$key] = $left;
            }
            if (($maxHp[$key] ?? 0) > 0) {
                $b = (int) ceil(max(0, $left) / $maxHp[$key] * 4);
                if (($bucket[$key] ?? 4) !== $b) {
                    $bucket[$key] = $b;
                    $invalidate();
                }
            }
            if ($left > 0) {
                return;
            }
            if ($type === 'edge') {
                unset($wHp[$key]);
                $standing = array_diff_key($standing, [$key => true]);
                $broken[] = [$t, $key, $id];
            } else {
                unset($sHp[$key]);
            }
            $destroyed[] = [$t, $key, $type];
            foreach ($live as &$o) {
                if (($o['lock']['key'] ?? null) === $key) {
                    $o['lock'] = null;
                    $o['smash'] = null;
                }
            }
            unset($o);
            $invalidate();
        };
        $fieldFor = function (string $kind, bool $frus) use (&$fields, &$fire, $map, $cfg, $waveNo, $hard, &$sHp, &$wHp, $slowTiles, $deathsMap, $profiles, &$bridged, &$t): array {
            $kind = Pathing::base($kind);
            $open = array_diff_key($wHp, array_filter($bridged, fn (int $until) => $until > $t));

            return $fields["$kind:$frus"] ??= Pathing::field($map, $cfg, $kind, $frus, $waveNo, $hard, $sHp, $open, $fire, $slowTiles, $deathsMap, $profiles[$kind]);
        };
        $dists = function () use ($map, $blocked, &$standing): array {
            return [
                'walk' => $map->distances($blocked, $standing),
                'fly' => $map->distances([]),
                'break' => $map->distances($blocked),
                'leap' => $map->distances($blocked),   // skirmishers vault barricades: only the towers in the way count
            ];
        };
        $paths = $dists();
        $dist = $costed ? $paths['fly'] : $paths['walk'];   // how near the core a tile is, for aiming
        $spawns = $map->spawns();
        $core = SiegeMap::core()->key();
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
        $champTiles = array_fill_keys(array_column(array_filter($defenders, fn (array $d) => $d['champion']), 'hex'), true);
        $emerge = $costed ? Pathing::emerge($map, array_keys($sHp), $hard) : null;   // where a Tunneler comes up
        $dockTicks = (int) ($cfg['dock_ticks'] ?? 15);
        $bridgeTicks = (int) ($cfg['bridge_ticks'] ?? 80);
        $tunnelTicks = (int) ($cfg['tunnel_ticks'] ?? 60);
        for (; $t < self::MAX_TICKS && ($pending !== [] || $live !== []); $t++) {
            // arrivals (a Tunneler comes up later, and somewhere else: beside the thickest of your defences)
            foreach ($pending as $pi => $e) {
                $under = ($e['kind'] ?? 'walk') === 'tunnel' && $costed && $emerge !== null;
                if ($t < $e['id'] * $spawnEvery + ($under ? $tunnelTicks : 0)) {
                    continue;
                }
                unset($pending[$pi]);
                $at = $under ? $emerge : $spawns[$e['lane']];
                // a lane whose way in has become much longer than the straight line makes its enemy impatient: it breaks walls sooner and hits harder
                $frus = false;
                if ($costed && ($e['kind'] ?? 'walk') !== 'fly' && $at->distanceTo(SiegeMap::core()) > 0) {
                    $own = $fieldFor($e['kind'] ?? 'walk', false)['dist'][$at->key()] ?? INF;
                    $frus = ! $under && $own / $at->distanceTo(SiegeMap::core()) > (float) ($cfg['frustration_ratio'] ?? 2.4);
                }
                $live[$e['id']] = ['e' => $e, 'hex' => $at, 'hp' => $e['hp'], 'ready' => $t + $e['move'], 'smash' => null, 'lock' => null, 'frus' => $frus, 'aim' => null];
                $out[$e['id']] = ['id' => $e['id'], 'unit' => $e['unit'], 'name' => $e['name'], 'tier' => $e['tier'], 'boss' => $e['boss'], 'hp' => $e['hp'], 'steps' => [[$t, $at->key()]], 'end' => null, 'kind' => $e['kind'] ?? 'walk', 'perk' => $e['perk'] ?? null, 'frustrated' => $frus];
            }
            $pending = array_values($pending);
            foreach ($bridged as $edge => $until) {
                if ($until === $t) {
                    $invalidate();
                }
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
                if ($costed && $kind !== 'fly') {
                    $f = $fieldFor($kind, $s['frus']);
                    if ($kind === 'artillery') {
                        // it shells the thickest knot of towers it can reach from where it is, and walks on until it can
                        $range = (int) ($cfg['artillery_range'] ?? 3);
                        if ($s['aim'] === null || ! isset($sHp[$s['aim']])) {
                            $s['aim'] = Pathing::cluster(array_keys(array_diff_key($sHp, $champTiles)), $s['hex'], $range);
                        }
                        if ($s['aim'] !== null && Hex::fromKey($s['aim'])->distanceTo($s['hex']) <= $range) {
                            $s['smash'] = $s['aim'];
                            $splash = (int) ($cfg['artillery_splash'] ?? 1);
                            foreach (array_keys($sHp) as $victim) {
                                if (Hex::fromKey((string) $victim)->distanceTo(Hex::fromKey($s['aim'])) <= $splash) {
                                    $hurt((string) $victim, 'tile', (int) ($s['e']['shell'] ?? 40), $id);
                                }
                            }
                            $shells[] = [$t, $id, $s['aim']];
                            $s['ready'] = $t + max(1, (int) ($s['e']['hit_every'] ?? 10)) * 2;

                            continue;
                        }
                        $s['smash'] = null;
                    }
                    $bias = [];
                    $crowd = (float) ($cfg['crowd'] ?? 0);
                    if ($crowd > 0) {
                        foreach ($live as $oid => $o) {
                            if ($oid !== $id) {
                                $bias[$o['hex']->key()] = ($bias[$o['hex']->key()] ?? 0) + $crowd;
                            }
                        }
                    }
                    $next = $map->next($s['hex'], $f['dist'], [], $f['extra'], $bias);
                    // it keeps at what it was breaking unless the way round has become much cheaper
                    $lock = $s['lock'];
                    if ($lock !== null) {
                        $stands = $lock['t'] === 'edge' ? isset($wHp[$lock['key']]) : isset($sHp[$lock['key']]);
                        $to = Hex::fromKey($lock['to']);
                        if (! $stands) {
                            $s['lock'] = $lock = null;
                        } elseif ($next === null || ($next->key() !== $lock['to'] && $map->via($s['hex'], $next, $f['dist'], $f['extra']) + (float) ($cfg['hysteresis'] ?? 3) < $map->via($s['hex'], $to, $f['dist'], $f['extra']))) {
                            $s['lock'] = $lock = null;
                        } else {
                            $next = $to;
                        }
                    }
                    // a tower that has been shooting it, if it is right beside it, becomes the thing to break
                    if ($lock === null && isset($lastHit[$id]) && $t - $lastHit[$id][1] <= (int) ($cfg['aggro_ticks'] ?? 30) && isset($sHp[$lastHit[$id][0]]) && Hex::fromKey($lastHit[$id][0])->distanceTo($s['hex']) === 1 && in_array($kind, $cfg['aggro_kinds'] ?? ['break'], true)) {
                        $s['lock'] = $lock = ['t' => 'tile', 'key' => $lastHit[$id][0], 'to' => $lastHit[$id][0]];
                        $next = Hex::fromKey($lastHit[$id][0]);
                    }
                    if ($next === null) {
                        $s['ready'] = $t + $s['e']['move'];

                        continue;
                    }
                    $edge = Board::edgeKey($s['hex'], $next);
                    $target = isset($wHp[$edge]) && ($bridged[$edge] ?? 0) <= $t ? ['t' => 'edge', 'key' => $edge] : (isset($sHp[$next->key()]) ? ['t' => 'tile', 'key' => $next->key()] : null);
                    // a Siege Tower docks against a wall and lets everyone over it for a while
                    if ($target !== null && $kind === 'ladder' && $target['t'] === 'edge') {
                        $s['smash'] = $target['key'];
                        $s['lock'] = [...$target, 'to' => $next->key()];
                        $s['dock'] ??= $t + $dockTicks;
                        if ($t >= $s['dock']) {
                            $bridged[$edge] = $t + $bridgeTicks;
                            $bridges[] = [$t, $edge, $id];
                            $s['dock'] = null;
                            $s['lock'] = null;
                            $invalidate();
                        }
                        $s['ready'] = $t + 1;

                        continue;
                    }
                    if ($target !== null) {
                        $s['lock'] = [...$target, 'to' => $next->key()];
                        $s['smash'] = $target['key'];
                        $hit = (int) ($s['e']['hit'] ?? ($cfg['defaults']['hit'] ?? 40));
                        $hurt($target['key'], $target['t'], intdiv($hit * ($s['frus'] ? (int) ($cfg['frustrated_hit_pct'] ?? 125) : 100), 100), $id);
                        $s['ready'] = $t + max(1, (int) ($s['e']['hit_every'] ?? ($cfg['defaults']['hit_every'] ?? 10)));

                        continue;
                    }
                    $s['smash'] = null;
                    $s['lock'] = null;
                } else {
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
                $step = $s['e']['move'] * ($map->stepCost($next) + (isset($slowTiles[$next->key()]) ? 1 : 0)) * (($slowUntil[$id] ?? 0) > $t ? 2 : 1);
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
                if ($cool[$i] > $t || ($costed && ! $d['champion'] && ! isset($sHp[$d['hex']]))) {
                    continue;   // resting, or knocked down
                }
                $from = Hex::fromKey($d['hex']);
                $inRange = array_filter($live, fn (array $s) => $s['hp'] > 0 && $s['hex']->distanceTo($from) <= $d['range'] && ($d['perk'] !== 'oil' || $s['smash'] !== null));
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
                    if (! $d['champion']) {
                        $lastHit[$id] = [$d['hex'], $t];
                    }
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
                    $deathsNow[$s['hex']->key()] = ($deathsNow[$s['hex']->key()] ?? 0) + 1;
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
            'smashes' => $smashes, 'bridges' => $bridges, 'shells' => $shells, 'emerge' => $emerge?->key(), 'breaches' => $breaches, 'destroyed' => $destroyed, 'wear' => ['structs' => $sHp, 'walls' => $wHp], 'deaths' => $deathsNow,
        ];
    }

    private static function armored(int $amount, int $armor): int
    {
        return $armor > 0 ? intdiv($amount * 100, 100 + $armor) : $amount;
    }
}
