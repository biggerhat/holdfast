<?php

namespace App\Game\Delve;

use App\Game\Hex\Hex;
use App\Game\Live\LiveSim;

/**
 * The dungeon as a live room (prototype). Up to three Champions walk a floor of hex rooms in real time: a room wakes when someone steps in,
 * its monsters (Gauntlet units, scaled down) come for the party, the door ahead opens when it is clear, and the last room's boss leaves the
 * stairs. Everyone standing on the stairs goes down: the party is healed, the fallen get up, and each Champion gets a skill point to spend
 * on its tree. A pure simulation like `LiveRoom`: ticks, intents, snapshots; nothing here knows about sockets.
 */
final class Delve implements LiveSim
{
    public int $tick = 0;

    public int $floorNumber = 1;

    public bool $over = false;

    private DelveFloor $floor;

    private int $layoutVersion = 1;

    /** @var array<int, array<string, mixed>> */
    private array $players = [];

    /** @var array<int, array<string, mixed>> */
    private array $monsters = [];

    private int $nextMonster = 1;

    /** @var array<int, true> rooms that have woken */
    private array $woken = [];

    /** @var array<int, true> rooms that are clear */
    private array $cleared = [0 => true];

    private bool $stairsOpen = false;

    private int $onStairsSince = 0;

    /** @var list<array<string, mixed>> */
    private array $events = [];

    private bool $touched = true;

    private bool $dirty = true;

    /** @var array<int, array<string, int>> distance from each living player over the open floor, for this tick */
    private array $fields = [];

    public function __construct(private int $seed = 1, private ?DelveRules $rules = null)
    {
        $this->rules ??= DelveRules::default();
        $this->floor = new DelveFloor($this->seed, 1, $this->rules);
    }

    // ---- seats ----------------------------------------------------------------------------------------------------------------

    public function join(string $sid, string $name, array $opts = []): ?int
    {
        $this->touched = true;
        foreach ($this->players as $seat => $p) {
            if ($p['sid'] === $sid) {
                $this->players[$seat]['away'] = null;

                return $seat;
            }
        }
        if ($this->over || count($this->players) >= (int) $this->rules->d['party_max']) {
            return null;
        }
        $champion = in_array($opts['champion'] ?? null, $this->rules->championIds(), true) ? $opts['champion'] : 'warden';
        $seat = 1;
        while (isset($this->players[$seat])) {
            $seat++;
        }
        $c = $this->rules->champion($champion);
        $this->players[$seat] = [
            'sid' => $sid, 'name' => mb_substr(trim($name) ?: "Delver {$seat}", 0, 20), 'champion' => $champion, 'hex' => $this->freeStart(),
            'hp' => $c['hp'], 'max' => $c['hp'], 'path' => [], 'stepAt' => 0, 'attackAt' => 0, 'focus' => null, 'down' => false, 'revive' => 0,
            'abilities' => [['id' => $c['base'], 'readyAt' => 0]], 'learned' => [], 'points' => (int) $this->rules->d['start_points'] + $this->floorNumber - 1,
            'mods' => [], 'rootUntil' => 0, 'shield' => 0, 'shieldUntil' => 0, 'rallyUntil' => 0, 'rallyPct' => 0, 'away' => null, 'kills' => 0,
        ];

        return $seat;
    }

    public function disconnect(int $seat): void
    {
        if (isset($this->players[$seat])) {
            $this->players[$seat]['away'] = $this->tick;
            $this->touched = true;
        }
    }

    public function leave(int $seat): void
    {
        unset($this->players[$seat]);
        $this->touched = true;
    }

    public function isEmpty(): bool
    {
        return $this->players === [];
    }

    public function tickNumber(): int
    {
        return $this->tick;
    }

    public function layoutVersion(): int
    {
        return $this->layoutVersion;
    }

    public function changed(): bool
    {
        return $this->dirty;
    }

    // ---- intents --------------------------------------------------------------------------------------------------------------

    public function intent(int $seat, array $intent): void
    {
        $p = $this->players[$seat] ?? null;
        if ($p === null || $this->over) {
            return;
        }
        $this->touched = true;
        $t = $intent['t'] ?? null;
        if ($t === 'learn') {
            $this->learn($seat, is_string($intent['node'] ?? null) ? $intent['node'] : '');

            return;
        }
        if ($p['down']) {
            return;
        }
        switch ($t) {
            case 'move':
                $to = $intent['to'] ?? null;
                if (is_string($to) && preg_match('/^-?\d{1,3},-?\d{1,3}$/', $to) && $this->standable($to)) {
                    $this->players[$seat]['path'] = $this->pathTo($p['hex'], $to, $seat);
                    $this->players[$seat]['focus'] = null;
                }
                break;
            case 'attack':
                $id = $intent['target'] ?? null;
                if (is_int($id) && isset($this->monsters[$id])) {
                    $this->players[$seat]['focus'] = $id;
                    $this->players[$seat]['path'] = [];
                }
                break;
            case 'cast':
                $slot = $intent['slot'] ?? null;
                $at = $intent['at'] ?? null;
                if (is_int($slot) && $slot >= 1 && $slot <= count($p['abilities'])) {
                    $this->cast($seat, $slot - 1, is_string($at) && preg_match('/^-?\d{1,3},-?\d{1,3}$/', $at) ? $at : null);
                }
                break;
            case 'stop':
                $this->players[$seat]['path'] = [];
                $this->players[$seat]['focus'] = null;
                break;
        }
    }

    // ---- the clock ------------------------------------------------------------------------------------------------------------

    public function step(): void
    {
        $this->events = [];
        $this->dirty = $this->touched;
        $this->touched = false;
        $this->tick++;
        $this->fields = [];
        if ($this->over) {
            return;
        }
        foreach ($this->players as $seat => $p) {
            if ($p['away'] !== null && $this->tick - $p['away'] > (int) $this->rules->d['grace_ticks']) {
                unset($this->players[$seat]);
            }
        }
        foreach (array_keys($this->players) as $seat) {
            $this->tickPlayer($seat);
        }
        $this->wakeRooms();
        foreach (array_keys($this->monsters) as $id) {
            $this->tickMonster($id);
        }
        $this->checkRooms();
        $this->checkStairs();
        $this->checkWipe();
        $this->dirty = $this->dirty || $this->events !== [] || $this->monsters !== [];
    }

    // ---- views ----------------------------------------------------------------------------------------------------------------

    public function snapshot(): array
    {
        $players = [];
        foreach ($this->players as $seat => $p) {
            $players[$seat] = [
                'name' => $p['name'], 'champion' => $p['champion'], 'title' => $this->rules->championName($p['champion']), 'hex' => $p['hex'], 'hp' => $p['hp'], 'max' => $p['max'], 'down' => $p['down'], 'revive' => $p['revive'],
                'away' => $p['away'] !== null, 'kills' => $p['kills'], 'points' => $p['points'], 'learned' => $p['learned'], 'shield' => $p['shield'], 'focus' => $p['focus'],
                'rooted' => $p['rootUntil'] > $this->tick, 'rally' => $p['rallyUntil'] > $this->tick,
                'slots' => array_map(fn (array $a) => ['id' => $a['id'], 'ready_at' => $a['readyAt'], 'cd' => $this->effective($p, $a['id'])['cooldown']], $p['abilities']),
            ];
        }
        $monsters = [];
        foreach ($this->monsters as $id => $m) {
            $monsters[$id] = ['u' => $m['u'], 'name' => $m['name'], 'hex' => $m['hex'], 'hp' => $m['hp'], 'max' => $m['max'], 'boss' => $m['boss'], 'rooted' => $m['rootUntil'] > $this->tick, 'marked' => $m['markUntil'] > $this->tick];
        }

        return [
            'tick' => $this->tick, 'floor' => $this->floorNumber, 'over' => $this->over, 'players' => $players, 'monsters' => $monsters,
            'doors' => array_keys(array_filter($this->floor->doors, fn (int $room) => ! isset($this->cleared[$room]))),
            'stairs' => $this->stairsOpen, 'events' => $this->events,
        ];
    }

    public function layout(): array
    {
        return [
            'game' => 'delve', 'floor' => $this->floorNumber, 'tick_ms' => (int) $this->rules->d['tick_ms'], 'tiles' => array_keys(array_diff_key($this->floor->tiles, $this->floor->pillars)),
            'pillars' => array_keys($this->floor->pillars), 'rooms' => array_column($this->floor->rooms, 'center'), 'stairs_at' => $this->floor->stairs,
            'abilities' => array_map(fn (array $a) => ['name' => $a['name'], 'mode' => $a['mode'], 'range' => $a['range'] ?? 0, 'text' => $a['text'], 'effects' => $a['effects']], $this->rules->d['abilities']),
            'max_actives' => (int) $this->rules->d['max_actives'], 'revive_ticks' => (int) $this->rules->d['revive']['ticks'],
        ];
    }

    public function privateFor(int $seat): array
    {
        $p = $this->players[$seat] ?? null;

        return $p === null ? [] : ['tree' => $this->rules->tree($p['champion']), 'champion' => $p['champion']];
    }

    // ---- floor and map --------------------------------------------------------------------------------------------------------

    private function standable(string $key): bool
    {
        if (! $this->floor->standable($key)) {
            return false;
        }
        $door = $this->floor->doors[$key] ?? null;

        return $door === null || isset($this->cleared[$door]);
    }

    private function occupant(string $key, ?int $exceptSeat = null, ?int $exceptMonster = null): bool
    {
        foreach ($this->players as $seat => $p) {
            if ($seat !== $exceptSeat && ! $p['down'] && $p['hex'] === $key) {
                return true;
            }
        }
        foreach ($this->monsters as $id => $m) {
            if ($id !== $exceptMonster && $m['hex'] === $key) {
                return true;
            }
        }

        return false;
    }

    private function freeStart(): string
    {
        $room = isset($this->cleared[0]) ? max(array_keys($this->cleared)) : 0;
        $center = Hex::fromKey($this->floor->rooms[$room]['center']);
        foreach ([$center, ...$center->ring(1), ...$center->ring(2)] as $h) {
            if ($this->standable($h->key()) && ! $this->occupant($h->key())) {
                return $h->key();
            }
        }

        return $center->key();
    }

    /**
     * The tiles to walk through, nearest first (empty when there is no way). With `$around` it goes round whoever is standing in the way,
     * and when the destination itself is taken it ends on the free tile nearest to it (so a whole party can crowd round the stairs).
     *
     * @return list<string>
     */
    private function pathTo(string $from, string $to, ?int $around = null): array
    {
        if ($from === $to) {
            return [];
        }
        $blocked = fn (string $k): bool => $around !== null && $k !== $to && $this->occupant($k, $around);
        $prev = [$from => null];
        $queue = [Hex::fromKey($from)];
        for ($i = 0; $i < count($queue); $i++) {
            $at = $queue[$i];
            if ($at->key() === $to) {
                break;
            }
            foreach ($at->neighbors() as $next) {
                $k = $next->key();
                if (! array_key_exists($k, $prev) && $this->standable($k) && ! $blocked($k)) {
                    $prev[$k] = $at->key();
                    $queue[] = $next;
                }
            }
        }
        $end = $to;
        if ($around !== null && ($this->occupant($to, $around) || ! array_key_exists($to, $prev))) {
            // settle for the nearest tile to the one asked for that can be reached and is free
            $goal = Hex::fromKey($to);
            $best = null;
            foreach ($queue as $h) {
                $k = $h->key();
                if ($k !== $from && ! $this->occupant($k, $around) && ($best === null || $h->distanceTo($goal) < $best[1])) {
                    $best = [$k, $h->distanceTo($goal)];
                }
            }
            if ($best === null) {
                return [];
            }
            $end = $best[0];
        }
        if (! array_key_exists($end, $prev)) {
            return [];
        }
        $path = [];
        for ($k = $end; $k !== $from; $k = $prev[$k]) {
            $path[] = $k;
        }

        return array_reverse($path);
    }

    /** @return array<string, int> how many steps from `$seat`'s tile to every open tile (built once a tick, when a monster wants it) */
    private function field(int $seat): array
    {
        if (isset($this->fields[$seat])) {
            return $this->fields[$seat];
        }
        $start = $this->players[$seat]['hex'];
        $dist = [$start => 0];
        $queue = [Hex::fromKey($start)];
        for ($i = 0; $i < count($queue); $i++) {
            foreach ($queue[$i]->neighbors() as $next) {
                $k = $next->key();
                if (! isset($dist[$k]) && $this->standable($k)) {
                    $dist[$k] = $dist[$queue[$i]->key()] + 1;
                    $queue[] = $next;
                }
            }
        }

        return $this->fields[$seat] = $dist;
    }

    // ---- players --------------------------------------------------------------------------------------------------------------

    /** @param array<string, mixed> $p @return array<string, int|float> */
    private function mod(array $p, string $key): int|float
    {
        return $p['mods'][$key] ?? 0;
    }

    private function tickPlayer(int $seat): void
    {
        $p = $this->players[$seat];
        if ($p['shieldUntil'] <= $this->tick && $p['shield'] > 0) {
            $this->players[$seat]['shield'] = 0;
        }
        if ($p['down']) {
            $this->tickDown($seat);

            return;
        }
        if ($p['away'] !== null) {
            return;
        }
        $regen = (int) $this->mod($p, 'regen');
        if ($regen > 0 && $this->tick % 20 === 0 && $p['hp'] < $p['max']) {
            $this->players[$seat]['hp'] = min($p['max'], $p['hp'] + $regen);
        }
        $c = $this->rules->champion($p['champion']);
        $range = $c['range'] + (int) $this->mod($p, 'range');
        $stepTicks = max(2, $c['step_ticks'] + (int) $this->mod($p, 'step_ticks'));
        $attackTicks = max(3, $c['attack_ticks'] + (int) $this->mod($p, 'attack_ticks'));
        // chasing and striking the one they picked
        $focus = $p['focus'];
        if ($focus !== null) {
            $m = $this->monsters[$focus] ?? null;
            if ($m === null) {
                $this->players[$seat]['focus'] = null;
            } elseif (Hex::fromKey($p['hex'])->distanceTo(Hex::fromKey($m['hex'])) <= $range) {
                $this->players[$seat]['path'] = [];
                if ($this->tick >= $p['attackAt']) {
                    $this->players[$seat]['attackAt'] = $this->tick + $attackTicks;
                    $this->strikeMonster($seat, $focus, (int) round($c['damage'] * (1 + $this->mod($p, 'damage_pct') / 100)), 'attack');
                }
            } elseif ($p['path'] === [] || $this->tick % 5 === 0) {
                $path = $this->pathTo($p['hex'], $m['hex']);
                $this->players[$seat]['path'] = array_slice($path, 0, max(0, count($path) - 1));
            }
        }
        $p = $this->players[$seat];
        if ($p['path'] !== [] && $this->tick >= $p['stepAt'] && $p['rootUntil'] <= $this->tick) {
            $next = $p['path'][0];
            if ($this->occupant($next, $seat) || ! $this->standable($next)) {
                $this->players[$seat]['path'] = [];
            } else {
                $this->players[$seat]['hex'] = $next;
                $this->players[$seat]['path'] = array_slice($p['path'], 1);
                $this->players[$seat]['stepAt'] = $this->tick + $stepTicks;
            }
        }
    }

    private function tickDown(int $seat): void
    {
        $p = $this->players[$seat];
        $here = Hex::fromKey($p['hex']);
        $helped = false;
        foreach ($this->players as $other => $o) {
            if ($other !== $seat && ! $o['down'] && $o['away'] === null && Hex::fromKey($o['hex'])->distanceTo($here) <= 1) {
                $helped = true;
            }
        }
        $this->players[$seat]['revive'] = $helped ? $p['revive'] + 1 : max(0, $p['revive'] - 1);
        if ($this->players[$seat]['revive'] >= (int) $this->rules->d['revive']['ticks']) {
            $this->standUp($seat, (int) $this->rules->d['revive']['hp_pct']);
        }
    }

    private function standUp(int $seat, int $pct): void
    {
        $this->players[$seat]['down'] = false;
        $this->players[$seat]['revive'] = 0;
        $this->players[$seat]['hp'] = max(1, intdiv($this->players[$seat]['max'] * $pct, 100));
        $this->events[] = ['e' => 'up', 'seat' => $seat];
    }

    private function hurt(int $seat, int $amount, ?int $byMonster): void
    {
        $p = $this->players[$seat];
        if ($p['down'] || $p['away'] !== null) {
            return;
        }
        $soak = min($p['shield'], $amount);
        $this->players[$seat]['shield'] -= $soak;
        $amount -= $soak;
        $hp = max(0, $p['hp'] - $amount);
        $this->players[$seat]['hp'] = $hp;
        $this->events[] = ['e' => 'hurt', 'seat' => $seat, 'dmg' => $amount + $soak, 'm' => $byMonster];
        $thorns = (int) $this->mod($p, 'thorns');
        if ($thorns > 0 && $byMonster !== null && isset($this->monsters[$byMonster]) && $this->monsters[$byMonster]['range'] <= 1) {
            $this->damageMonster($seat, $byMonster, $thorns);
        }
        if ($hp === 0) {
            $this->players[$seat]['down'] = true;
            $this->players[$seat]['path'] = [];
            $this->players[$seat]['focus'] = null;
            $this->players[$seat]['revive'] = 0;
            $this->events[] = ['e' => 'down', 'seat' => $seat];
        }
    }

    // ---- damage and abilities -------------------------------------------------------------------------------------------------

    /** A hit from a player: scaled by what they have going (rally, mark, execute), then dealt. */
    private function strikeMonster(int $seat, int $id, int $base, string $how): void
    {
        $p = $this->players[$seat];
        $m = $this->monsters[$id];
        $mult = 1.0;
        if ($p['rallyUntil'] > $this->tick) {
            $mult *= 1 + $p['rallyPct'] / 100;
        }
        if ($m['markUntil'] > $this->tick) {
            $mult *= 1 + $m['markPct'] / 100;
        }
        if ($this->mod($p, 'execute') > 0 && $m['hp'] <= $m['max'] * 0.3) {
            $mult *= 1 + $this->mod($p, 'execute') / 100;
        }
        $this->damageMonster($seat, $id, max(1, (int) round($base * $mult)), $how);
    }

    private function damageMonster(int $seat, int $id, int $amount, string $how = 'thorns'): void
    {
        $m = $this->monsters[$id] ?? null;
        if ($m === null) {
            return;
        }
        $hp = max(0, $m['hp'] - $amount);
        $this->monsters[$id]['hp'] = $hp;
        $this->events[] = ['e' => 'hit', 'seat' => $seat, 'm' => $id, 'dmg' => $amount, 'how' => $how];
        if ($hp > 0) {
            return;
        }
        unset($this->monsters[$id]);
        $this->events[] = ['e' => 'kill', 'seat' => $seat, 'm' => $id, 'name' => $m['name'], 'boss' => $m['boss']];
        if (! isset($this->players[$seat])) {
            return;   // a collision or a trap did it: nobody gets the credit
        }
        $this->players[$seat]['kills']++;
        $refund = (int) $this->mod($this->players[$seat], 'kill_refund');
        if ($refund > 0) {
            foreach ($this->players[$seat]['abilities'] as $i => $a) {
                $left = $a['readyAt'] - $this->tick;
                if ($left > 0) {
                    $this->players[$seat]['abilities'][$i]['readyAt'] = $this->tick + (int) ceil($left * (100 - $refund) / 100);
                }
            }
        }
    }

    /**
     * An ability with the player's upgrades and rest-reducing mods folded in.
     *
     * @param  array<string, mixed>  $p
     * @return array<string, mixed>
     */
    private function effective(array $p, string $id): array
    {
        $def = $this->rules->ability($id);
        $up = ['amount_pct' => 0, 'radius' => 0, 'push' => 0, 'cooldown_pct' => 0, 'ticks' => 0, 'root_ticks' => 0];
        foreach ($p['learned'] as $nodeId) {
            $n = $this->rules->node($p['champion'], $nodeId);
            if ($n && $n['type'] === 'upgrade' && $n['ability'] === $id) {
                foreach ($n['upgrade'] as $k => $v) {
                    $up[$k] = ($up[$k] ?? 0) + $v;
                }
            }
        }
        $def['cooldown'] = max(10, (int) round($def['cooldown'] * (1 + ($up['cooldown_pct'] + $this->mod($p, 'cooldown_pct')) / 100)));
        foreach ($def['effects'] as $i => $e) {
            if ($e['type'] === 'damage') {
                $def['effects'][$i]['amount'] = (int) round($e['amount'] * (1 + $up['amount_pct'] / 100));
                $def['effects'][$i]['radius'] = $e['radius'] + $up['radius'];
            }
            if (in_array($e['type'], ['heal', 'ward'], true)) {
                $def['effects'][$i]['amount'] = (int) round($e['amount'] * (1 + $up['amount_pct'] / 100));
            }
            if (in_array($e['type'], ['ward', 'mark', 'rally'], true)) {
                $def['effects'][$i]['ticks'] = $e['ticks'] + $up['ticks'];
            }
            if ($e['type'] === 'rally') {
                $def['effects'][$i]['radius'] = $e['radius'] + $up['radius'];
            }
            if ($e['type'] === 'root') {
                $def['effects'][$i]['ticks'] = $e['ticks'] + $up['root_ticks'];
            }
        }
        $def['push_after'] = $up['push'];

        return $def;
    }

    private function cast(int $seat, int $slot, ?string $at): void
    {
        $p = $this->players[$seat];
        $a = $p['abilities'][$slot];
        if ($this->tick < $a['readyAt']) {
            return;
        }
        $def = $this->effective($p, $a['id']);
        $from = Hex::fromKey($p['hex']);
        $target = null;
        $dest = null;
        if ($def['mode'] === 'enemy') {
            $target = $this->enemyFor($from, $at, (int) $def['range']);
            if ($target === null) {
                return;
            }
        } elseif ($def['mode'] === 'tile') {
            if ($at === null || ! $this->standable($at) || $this->occupant($at, $seat) || $from->distanceTo(Hex::fromKey($at)) > (int) $def['range']) {
                return;
            }
            $dest = $at;
        }
        $this->players[$seat]['abilities'][$slot]['readyAt'] = $this->tick + (int) $def['cooldown'];
        $this->events[] = ['e' => 'cast', 'seat' => $seat, 'ability' => $a['id'], 'at' => $target !== null ? $this->monsters[$target]['hex'] : ($dest ?? $p['hex'])];
        $hit = [];
        foreach ($def['effects'] as $e) {
            $this->applyEffect($seat, $e, $target, $dest, $hit);
        }
        if ($def['push_after'] !== 0) {
            foreach ($hit as $id) {
                $this->pushAway($id, $this->players[$seat]['hex'], (int) $def['push_after']);
            }
        }
    }

    /** The monster an aimed ability goes for: the one on the tile aimed at, else the nearest in reach. */
    private function enemyFor(Hex $from, ?string $at, int $range): ?int
    {
        $best = null;
        $bestD = PHP_INT_MAX;
        foreach ($this->monsters as $id => $m) {
            $d = $from->distanceTo(Hex::fromKey($m['hex']));
            if ($d > $range) {
                continue;
            }
            if ($at !== null && $m['hex'] === $at) {
                return $id;
            }
            if ($d < $bestD) {
                [$best, $bestD] = [$id, $d];
            }
        }

        return $best;
    }

    /**
     * @param  array<string, mixed>  $e
     * @param  list<int>  $hit
     */
    private function applyEffect(int $seat, array $e, ?int $target, ?string $dest, array &$hit): void
    {
        $p = $this->players[$seat];
        $scale = 1 + $this->mod($p, 'damage_pct') / 100;
        switch ($e['type']) {
            case 'dash':
                $to = $dest;
                if ($e['to'] === 'target' && $target !== null) {
                    $t = Hex::fromKey($this->monsters[$target]['hex']);
                    $from = Hex::fromKey($p['hex']);
                    $best = null;
                    foreach ($t->neighbors() as $n) {
                        if ($this->standable($n->key()) && ! $this->occupant($n->key(), $seat) && ($best === null || $n->distanceTo($from) < $best->distanceTo($from))) {
                            $best = $n;
                        }
                    }
                    $to = $best?->key();
                }
                if ($to !== null) {
                    $this->events[] = ['e' => 'dash', 'seat' => $seat, 'from' => $p['hex'], 'to' => $to];
                    $this->players[$seat]['hex'] = $to;
                    $this->players[$seat]['path'] = [];
                }
                break;
            case 'damage':
                $center = $e['at'] === 'target' && $target !== null && isset($this->monsters[$target]) ? Hex::fromKey($this->monsters[$target]['hex']) : Hex::fromKey($this->players[$seat]['hex']);
                $ids = [];
                foreach ($this->monsters as $id => $m) {
                    if (($e['at'] === 'target' && $e['radius'] === 0) ? $id === $target : Hex::fromKey($m['hex'])->distanceTo($center) <= $e['radius']) {
                        $ids[] = $id;
                    }
                }
                foreach ($ids as $id) {
                    if (isset($this->monsters[$id])) {
                        $this->strikeMonster($seat, $id, (int) round($e['amount'] * $scale), 'ability');
                        $hit[] = $id;
                    }
                }
                break;
            case 'push':
                foreach ($this->aimedAt($e, $target, $hit) as $id) {
                    $this->pushAway($id, $this->players[$seat]['hex'], (int) $e['amount']);
                }
                break;
            case 'pull':
                foreach ($this->aimedAt($e, $target, $hit) as $id) {
                    $this->pushAway($id, $this->players[$seat]['hex'], -(int) $e['amount']);
                }
                break;
            case 'root':
                foreach ($this->aimedAt($e, $target, $hit) as $id) {
                    $this->monsters[$id]['rootUntil'] = $this->tick + (int) $e['ticks'];
                }
                break;
            case 'mark':
                foreach ($this->aimedAt($e, $target, $hit) as $id) {
                    $this->monsters[$id]['markUntil'] = $this->tick + (int) $e['ticks'];
                    $this->monsters[$id]['markPct'] = (int) $e['pct'];
                }
                break;
            case 'ward':
                $this->players[$seat]['shield'] = (int) $e['amount'];
                $this->players[$seat]['shieldUntil'] = $this->tick + (int) $e['ticks'];
                break;
            case 'heal':
                $this->players[$seat]['hp'] = min($p['max'], $this->players[$seat]['hp'] + (int) $e['amount']);
                break;
            case 'rally':
                $center = Hex::fromKey($p['hex']);
                foreach ($this->players as $s => $o) {
                    if (! $o['down'] && Hex::fromKey($o['hex'])->distanceTo($center) <= $e['radius']) {
                        $this->players[$s]['rallyUntil'] = $this->tick + (int) $e['ticks'];
                        $this->players[$s]['rallyPct'] = (int) $e['pct'];
                    }
                }
                break;
        }
    }

    /**
     * Who an effect lands on: the one aimed at, or (`at: hit`) everything the ability's damage just reached.
     *
     * @param  array<string, mixed>  $e
     * @param  list<int>  $hit
     * @return list<int>
     */
    private function aimedAt(array $e, ?int $target, array $hit): array
    {
        $ids = ($e['at'] ?? 'target') === 'hit' ? $hit : ($target !== null ? [$target] : []);

        return array_values(array_filter($ids, fn (int $id) => isset($this->monsters[$id])));
    }

    /** Shove a monster `$n` tiles straight away from a tile (a negative `$n` drags it closer); a wall or another body stops it, and costs it a little. */
    private function pushAway(int $id, string $from, int $n): void
    {
        $m = $this->monsters[$id] ?? null;
        if ($m === null || $n === 0) {
            return;
        }
        $origin = Hex::fromKey($from);
        for ($i = 0; $i < abs($n); $i++) {
            $at = Hex::fromKey($this->monsters[$id]['hex']);
            $best = null;
            foreach ($at->neighbors() as $cand) {
                $score = $cand->distanceTo($origin);
                $wanted = $n > 0 ? $score > $at->distanceTo($origin) : $score < $at->distanceTo($origin);
                if ($wanted && ($best === null || ($n > 0 ? $score > $best[1] : $score < $best[1]))) {
                    $best = [$cand, $score];
                }
            }
            if ($best === null || ! $this->standable($best[0]->key()) || $this->occupant($best[0]->key(), null, $id)) {
                if ($n > 0) {
                    $this->damageMonster(0, $id, (int) $this->rules->d['collision_damage'], 'collision');
                }

                return;
            }
            $this->monsters[$id]['hex'] = $best[0]->key();
        }
    }

    // ---- the tree -------------------------------------------------------------------------------------------------------------

    private function learn(int $seat, string $id): void
    {
        $p = $this->players[$seat];
        $n = $this->rules->node($p['champion'], $id);
        if ($n === null || $p['points'] < 1 || in_array($id, $p['learned'], true)) {
            return;
        }
        // a tier opens with a point fewer than its number spent in its branch
        $spent = 0;
        foreach ($p['learned'] as $l) {
            $ln = $this->rules->node($p['champion'], $l);
            $spent += $ln && $ln['branch'] === $n['branch'] ? 1 : 0;
        }
        if ($spent < $n['tier'] - 1) {
            return;
        }
        if ($n['type'] === 'active') {
            if (count($p['abilities']) >= (int) $this->rules->d['max_actives']) {
                return;
            }
            $this->players[$seat]['abilities'][] = ['id' => $n['ability'], 'readyAt' => 0];
        }
        if ($n['type'] === 'upgrade' && ! in_array($n['ability'], array_column($p['abilities'], 'id'), true)) {
            return;   // an upgrade needs the ability it upgrades
        }
        $this->players[$seat]['points']--;
        $this->players[$seat]['learned'][] = $id;
        $this->recompute($seat);
        $this->events[] = ['e' => 'learn', 'seat' => $seat, 'node' => $id];
    }

    /** Fold the passives into one table, and keep Health in step. */
    private function recompute(int $seat): void
    {
        $p = $this->players[$seat];
        $mods = [];
        foreach ($p['learned'] as $l) {
            $n = $this->rules->node($p['champion'], $l);
            foreach ($n['mods'] ?? [] as $k => $v) {
                $mods[$k] = ($mods[$k] ?? 0) + $v;
            }
        }
        $max = (int) round($this->rules->champion($p['champion'])['hp'] * (1 + ($mods['hp_pct'] ?? 0) / 100));
        $this->players[$seat]['mods'] = $mods;
        $this->players[$seat]['hp'] = min($max, $p['hp'] + max(0, $max - $p['max']));
        $this->players[$seat]['max'] = $max;
    }

    // ---- monsters and rooms ---------------------------------------------------------------------------------------------------

    private function wakeRooms(): void
    {
        foreach ($this->floor->rooms as $i => $room) {
            if ($i === 0 || isset($this->woken[$i])) {
                continue;
            }
            foreach ($this->players as $p) {
                if (! $p['down'] && $p['away'] === null && in_array($p['hex'], $room['tiles'], true)) {
                    $this->wake($i);
                    break;
                }
            }
        }
    }

    private function wake(int $room): void
    {
        $this->woken[$room] = true;
        $m = $this->rules->d['monster'];
        $party = max(1, count($this->players));
        $pool = $this->rules->pool($this->floorNumber);
        $boss = $this->floor->rooms[$room]['kind'] === 'boss';
        $count = min((int) $m['max_count'], (int) $m['base_count'] + ($this->floorNumber - 1) * (int) $m['count_per_floor'] + ($party - 1) * (int) $m['party_extra']);
        $spots = $this->floor->spots($room, $boss ? (int) $m['adds'] + $party - 1 : $count);
        foreach ($spots as $k => $hex) {
            $this->spawn($this->rules->monster($pool[$this->floor->dice($room, $k, count($pool))], $this->floorNumber), $hex, $room);
        }
        if ($boss) {
            $this->spawn($this->rules->monster($this->rules->boss($this->floorNumber), $this->floorNumber, true), $this->floor->rooms[$room]['center'], $room);
        }
        $this->events[] = ['e' => 'wake', 'room' => $room];
    }

    /** @param array<string, mixed> $m */
    private function spawn(array $m, string $hex, int $room): void
    {
        $this->monsters[$this->nextMonster++] = [
            'u' => $m['id'], 'name' => $m['name'], 'hex' => $hex, 'hp' => $m['hp'], 'max' => $m['hp'], 'damage' => $m['damage'], 'range' => $m['range'], 'atk' => $m['attack_ticks'],
            'move' => $m['move_ticks'], 'attackAt' => $this->tick + 8, 'stepAt' => $this->tick, 'boss' => $m['boss'], 'room' => $room, 'rootUntil' => 0, 'markUntil' => 0, 'markPct' => 0, 'target' => null,
        ];
    }

    private function tickMonster(int $id): void
    {
        $m = $this->monsters[$id] ?? null;
        if ($m === null) {
            return;   // killed earlier this tick (thorns)
        }
        $target = $m['target'];
        if ($target === null || ! isset($this->players[$target]) || $this->players[$target]['down'] || $this->players[$target]['away'] !== null || $this->tick % 10 === 0) {
            $target = $this->nearestPlayer(Hex::fromKey($m['hex']));
            $this->monsters[$id]['target'] = $target;
        }
        if ($target === null) {
            return;
        }
        $to = Hex::fromKey($this->players[$target]['hex']);
        $d = Hex::fromKey($m['hex'])->distanceTo($to);
        if ($d <= $m['range']) {
            if ($this->tick >= $m['attackAt']) {
                $this->monsters[$id]['attackAt'] = $this->tick + $m['atk'];
                $this->hurt($target, $m['damage'], $id);
            }

            return;
        }
        if ($this->tick < $m['stepAt'] || $m['rootUntil'] > $this->tick) {
            return;
        }
        $field = $this->field($target);
        $here = $field[$m['hex']] ?? PHP_INT_MAX;
        $best = null;
        foreach (Hex::fromKey($m['hex'])->neighbors() as $n) {
            $k = $n->key();
            $v = $field[$k] ?? PHP_INT_MAX;
            if ($v < $here && ! $this->occupant($k, null, $id) && ($best === null || $v < $best[1])) {
                $best = [$k, $v];
            }
        }
        if ($best !== null) {
            $this->monsters[$id]['hex'] = $best[0];
            $this->monsters[$id]['stepAt'] = $this->tick + $m['move'];
        }
    }

    private function nearestPlayer(Hex $from): ?int
    {
        $best = null;
        $bestD = (int) $this->rules->d['monster']['aggro'];
        foreach ($this->players as $seat => $p) {
            if ($p['down'] || $p['away'] !== null) {
                continue;
            }
            $d = $from->distanceTo(Hex::fromKey($p['hex']));
            if ($d <= $bestD) {
                [$best, $bestD] = [$seat, $d];
            }
        }

        return $best;
    }

    private function checkRooms(): void
    {
        foreach (array_keys($this->woken) as $room) {
            if (isset($this->cleared[$room]) || array_filter($this->monsters, fn (array $m) => $m['room'] === $room) !== []) {
                continue;
            }
            $this->cleared[$room] = true;
            $this->events[] = ['e' => 'cleared', 'room' => $room];
            foreach ($this->players as $seat => $p) {
                if (! $p['down'] && $p['away'] === null) {
                    $this->players[$seat]['hp'] = min($p['max'], $p['hp'] + intdiv($p['max'] * (int) $this->rules->d['clear_heal_pct'], 100));
                }
            }
            if ($this->floor->rooms[$room]['kind'] === 'boss') {
                $this->stairsOpen = true;
            }
        }
    }

    private function checkStairs(): void
    {
        if (! $this->stairsOpen) {
            return;
        }
        $stairs = Hex::fromKey($this->floor->stairs);
        $living = array_filter($this->players, fn (array $p) => ! $p['down'] && $p['away'] === null);
        $ready = $living !== [] && array_filter($living, fn (array $p) => Hex::fromKey($p['hex'])->distanceTo($stairs) > 1) === [];
        $this->onStairsSince = $ready ? ($this->onStairsSince ?: $this->tick) : 0;
        if ($ready && $this->tick - $this->onStairsSince >= (int) $this->rules->d['stairs_ticks']) {
            $this->descend();
        }
    }

    private function descend(): void
    {
        $this->floorNumber++;
        $this->floor = new DelveFloor($this->seed, $this->floorNumber, $this->rules);
        $this->monsters = [];
        $this->woken = [];
        $this->cleared = [0 => true];
        $this->stairsOpen = false;
        $this->onStairsSince = 0;
        $this->layoutVersion++;
        $starts = $this->floor->startTiles(count($this->players));
        $i = 0;
        foreach (array_keys($this->players) as $seat) {
            $this->players[$seat]['hex'] = $starts[$i++ % count($starts)];
            $this->players[$seat]['hp'] = $this->players[$seat]['max'];
            $this->players[$seat]['down'] = false;
            $this->players[$seat]['revive'] = 0;
            $this->players[$seat]['path'] = [];
            $this->players[$seat]['focus'] = null;
            $this->players[$seat]['points']++;
            $this->players[$seat]['shield'] = 0;
        }
        $this->events[] = ['e' => 'descend', 'floor' => $this->floorNumber];
    }

    private function checkWipe(): void
    {
        if ($this->players !== [] && array_filter($this->players, fn (array $p) => ! $p['down']) === []) {
            $this->over = true;
            $this->events[] = ['e' => 'wipe', 'floor' => $this->floorNumber];
        }
    }
}
