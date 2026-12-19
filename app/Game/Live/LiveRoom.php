<?php

namespace App\Game\Live;

use App\Game\Hex\Hex;
use App\Game\Hex\HexGrid;

/**
 * One live room, as a pure simulation (the spike for real-time play: no sockets, no clock, no database in here).
 *
 * Time is counted in ticks (`TICK_MS` each); the server calls `step()` on a fixed clock and tests call it by hand. Players stand on
 * hex tiles and move one tile every `STEP_TICKS`; an attack lands on a tile within `RANGE`, then rests `ATTACK_TICKS`. A fallen player is
 * back after `RESPAWN_TICKS`; the first to `WIN_KILLS` ends the room. Clients send **intents** (`intent()`), the server applies them on
 * the next step and tells everyone what changed in `snapshot()`.
 */
final class LiveRoom implements LiveSim
{
    public const TICK_MS = 100;

    public const RADIUS = 5;

    public const MAX_SEATS = 4;

    public const HP = 10;

    public const STEP_TICKS = 3;

    public const RANGE = 2;

    public const DAMAGE = 2;

    public const ATTACK_TICKS = 8;

    /** an attack asked for too early (or a step too far) is kept this long before it is dropped */
    public const BUFFER_TICKS = 4;

    public const RESPAWN_TICKS = 30;

    public const WIN_KILLS = 5;

    /** a player who dropped out of the connection keeps their place this long */
    public const GRACE_TICKS = 300;

    /** the four corners, one per seat */
    private const SPAWNS = ['5,0', '-5,0', '0,5', '0,-5'];

    /** a few blocks to walk round (point-symmetric, so no seat has the better side) */
    private const WALLS = ['2,-1', '-2,1', '1,2', '-1,-2', '3,-4', '-3,4', '0,3', '0,-3', '-2,-2', '2,2'];

    public int $tick = 0;

    public ?int $winner = null;

    /**
     * @var array<int, array{sid: string, name: string, hex: string, hp: int, kills: int, deaths: int, path: list<string>, stepAt: int, attackAt: int, strike: ?array{target: int, until: int}, downUntil: ?int, away: ?int}>
     */
    private array $players = [];

    /** @var array<string, true> */
    private array $walls = [];

    private HexGrid $grid;

    /** @var list<array<string, mixed>> what happened in the last step */
    private array $events = [];

    /** something that is not an event changed since the last step (a join, a walk asked for): the table needs a new snapshot */
    private bool $touched = false;

    private bool $dirty = true;

    public function __construct()
    {
        $this->grid = HexGrid::hexagon(self::RADIUS);
        $this->walls = array_fill_keys(self::WALLS, true);
    }

    /** A free seat for a player with this session id (the same one again gets their old seat back), or null when the room is full or over. */
    public function join(string $sid, string $name, array $opts = []): ?int
    {
        $this->touched = true;
        foreach ($this->players as $seat => $p) {
            if ($p['sid'] === $sid) {
                $this->players[$seat]['away'] = null;

                return $seat;
            }
        }
        if ($this->winner !== null) {
            return null;
        }
        for ($seat = 1; $seat <= self::MAX_SEATS; $seat++) {
            if (! isset($this->players[$seat])) {
                $this->players[$seat] = [
                    'sid' => $sid, 'name' => mb_substr(trim($name) ?: "Guest {$seat}", 0, 20), 'hex' => self::SPAWNS[$seat - 1], 'hp' => self::HP, 'kills' => 0, 'deaths' => 0,
                    'path' => [], 'stepAt' => 0, 'attackAt' => 0, 'strike' => null, 'downUntil' => null, 'away' => null,
                ];

                return $seat;
            }
        }

        return null;
    }

    /** The connection went away: the seat is kept for a while, then freed. */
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

    public function tickNumber(): int
    {
        return $this->tick;
    }

    public function layoutVersion(): int
    {
        return 1;
    }

    public function privateFor(int $seat): array
    {
        return [];
    }

    public function isEmpty(): bool
    {
        return $this->players === [];
    }

    /** Is anyone still connected (or within the grace period)? */
    public function seats(): int
    {
        return count($this->players);
    }

    /**
     * What a player asks for. `move` (`to`: a tile key) walks there one tile at a time; `attack` (`target`: a seat) strikes when in range
     * and ready; `stop` drops the walk. Anything else, or anything malformed, is ignored: the room never trusts a client.
     *
     * @param  array<string, mixed>  $intent
     */
    public function intent(int $seat, array $intent): void
    {
        $p = $this->players[$seat] ?? null;
        if ($p === null || $this->winner !== null || $p['downUntil'] !== null) {
            return;
        }
        $this->touched = true;
        switch ($intent['t'] ?? null) {
            case 'move':
                $to = $intent['to'] ?? null;
                if (! is_string($to) || ! preg_match('/^-?\d{1,2},-?\d{1,2}$/', $to)) {
                    return;
                }
                $this->players[$seat]['path'] = $this->pathTo(Hex::fromKey($p['hex']), Hex::fromKey($to));
                break;
            case 'attack':
                $target = $intent['target'] ?? null;
                if (is_int($target) && $target !== $seat && isset($this->players[$target])) {
                    $this->players[$seat]['strike'] = ['target' => $target, 'until' => $this->tick + self::BUFFER_TICKS];
                }
                break;
            case 'stop':
                $this->players[$seat]['path'] = [];
                break;
        }
    }

    /** Advance the room by one tick. */
    public function step(): void
    {
        $this->events = [];
        $this->dirty = $this->touched;
        $this->touched = false;
        $this->tick++;
        if ($this->winner !== null) {
            return;
        }
        foreach ($this->players as $seat => $p) {
            if ($p['away'] !== null && $this->tick - $p['away'] > self::GRACE_TICKS) {
                unset($this->players[$seat]);
                $this->events[] = ['e' => 'left', 'seat' => $seat];
            }
        }
        foreach (array_keys($this->players) as $seat) {
            $this->respawn($seat);
            $this->walk($seat);
        }
        foreach (array_keys($this->players) as $seat) {
            $this->strike($seat);
        }
        $this->dirty = $this->dirty || $this->events !== [];
    }

    /** Did anything the clients draw change in the last step? (Cooldowns are not: the client counts them from `ready_at`.) */
    public function changed(): bool
    {
        return $this->dirty;
    }

    /** @return array<string, mixed> everything a client needs to draw the room, and what just happened in it */
    public function snapshot(): array
    {
        $players = [];
        foreach ($this->players as $seat => $p) {
            $players[$seat] = [
                'name' => $p['name'], 'hex' => $p['hex'], 'hp' => $p['hp'], 'kills' => $p['kills'], 'deaths' => $p['deaths'],
                'down' => $p['downUntil'] !== null, 'moving' => $p['path'] !== [],
                'ready_at' => $p['attackAt'], 'away' => $p['away'] !== null,
            ];
        }

        return ['tick' => $this->tick, 'players' => $players, 'winner' => $this->winner, 'events' => $this->events];
    }

    /** What never changes, sent once on joining. @return array<string, mixed> */
    public function layout(): array
    {
        return [
            'radius' => self::RADIUS, 'walls' => array_keys($this->walls), 'tick_ms' => self::TICK_MS, 'step_ticks' => self::STEP_TICKS,
            'range' => self::RANGE, 'hp' => self::HP, 'attack_ticks' => self::ATTACK_TICKS, 'win_kills' => self::WIN_KILLS,
        ];
    }

    public function standable(Hex $hex): bool
    {
        return $this->grid->contains($hex) && ! isset($this->walls[$hex->key()]);
    }

    /** @return list<string> the tiles to walk through, nearest first (an open way round the blocks; empty when there is none) */
    private function pathTo(Hex $from, Hex $to): array
    {
        if (! $this->standable($to) || $from->equals($to)) {
            return [];
        }
        $prev = [$from->key() => null];
        $queue = [$from];
        for ($i = 0; $i < count($queue); $i++) {
            $at = $queue[$i];
            if ($at->equals($to)) {
                break;
            }
            foreach ($at->neighbors() as $next) {
                if (array_key_exists($next->key(), $prev) || ! $this->standable($next)) {
                    continue;
                }
                $prev[$next->key()] = $at->key();
                $queue[] = $next;
            }
        }
        if (! array_key_exists($to->key(), $prev)) {
            return [];
        }
        $path = [];
        for ($key = $to->key(); $key !== $from->key(); $key = $prev[$key]) {
            $path[] = $key;
        }

        return array_reverse($path);
    }

    private function occupant(string $hex, int $except): ?int
    {
        foreach ($this->players as $seat => $p) {
            if ($seat !== $except && $p['downUntil'] === null && $p['hex'] === $hex) {
                return $seat;
            }
        }

        return null;
    }

    private function walk(int $seat): void
    {
        $p = $this->players[$seat];
        if ($p['downUntil'] !== null || $p['path'] === [] || $this->tick < $p['stepAt']) {
            return;
        }
        $next = $p['path'][0];
        if ($this->occupant($next, $seat) !== null) {
            $this->players[$seat]['path'] = [];   // someone stands in the way: stop, and the player asks again

            return;
        }
        $this->players[$seat]['hex'] = $next;
        $this->players[$seat]['path'] = array_slice($p['path'], 1);
        $this->players[$seat]['stepAt'] = $this->tick + self::STEP_TICKS;
        $this->events[] = ['e' => 'step', 'seat' => $seat, 'from' => $p['hex'], 'to' => $next];
    }

    private function strike(int $seat): void
    {
        $p = $this->players[$seat] ?? null;
        $strike = $p['strike'] ?? null;
        if ($p === null || $strike === null) {
            return;
        }
        $target = $this->players[$strike['target']] ?? null;
        if ($target === null || $target['downUntil'] !== null || $this->tick > $strike['until'] || $p['downUntil'] !== null) {
            $this->players[$seat]['strike'] = null;

            return;
        }
        if ($this->tick < $p['attackAt'] || Hex::fromKey($p['hex'])->distanceTo(Hex::fromKey($target['hex'])) > self::RANGE) {
            return;   // not ready or out of reach: it stays queued until `until`
        }
        $this->players[$seat]['strike'] = null;
        $this->players[$seat]['attackAt'] = $this->tick + self::ATTACK_TICKS;
        $hp = max(0, $target['hp'] - self::DAMAGE);
        $this->players[$strike['target']]['hp'] = $hp;
        $this->events[] = ['e' => 'hit', 'from' => $seat, 'to' => $strike['target'], 'dmg' => self::DAMAGE, 'hp' => $hp];
        if ($hp > 0) {
            return;
        }
        $this->players[$strike['target']]['downUntil'] = $this->tick + self::RESPAWN_TICKS;
        $this->players[$strike['target']]['path'] = [];
        $this->players[$strike['target']]['deaths']++;
        $this->players[$seat]['kills']++;
        $this->events[] = ['e' => 'down', 'seat' => $strike['target'], 'by' => $seat];
        if ($this->players[$seat]['kills'] >= self::WIN_KILLS) {
            $this->winner = $seat;
            $this->events[] = ['e' => 'win', 'seat' => $seat];
        }
    }

    private function respawn(int $seat): void
    {
        $p = $this->players[$seat];
        if ($p['downUntil'] === null || $this->tick < $p['downUntil']) {
            return;
        }
        $spawn = self::SPAWNS[$seat - 1];
        $this->players[$seat]['hex'] = $spawn;
        $this->players[$seat]['hp'] = self::HP;
        $this->players[$seat]['downUntil'] = null;
        $this->events[] = ['e' => 'up', 'seat' => $seat, 'hex' => $spawn];
    }
}
