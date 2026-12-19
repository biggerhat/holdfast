<?php

namespace App\Game\Delve;

use App\Game\Hex\Hex;

/**
 * One floor of the dungeon: a chain of hex rooms along the q axis joined by short corridors. The first room is where the party stands,
 * the last holds the boss (and, once it falls, the stairs); a door in each corridor stays shut until the room behind it is cleared.
 * Everything comes from the seed and the floor number, so a floor is the same wherever it is built.
 */
final class DelveFloor
{
    /** @var array<string, true> every tile that can be stood on once the doors are open */
    public array $tiles = [];

    /** @var array<string, true> pillars inside rooms: tiles of the room that cannot be stood on */
    public array $pillars = [];

    /** @var list<array{center: string, tiles: list<string>, entry: string, kind: string}> */
    public array $rooms = [];

    /** @var array<string, int> door tile => the room whose clearing opens it */
    public array $doors = [];

    public string $stairs;

    private int $seed;

    public function __construct(int $seed, public int $floor, private DelveRules $rules)
    {
        $this->seed = $seed * 7919 + $floor * 104729;
        $radius = (int) $rules->d['room_radius'];
        $gap = (int) $rules->d['room_gap'];
        $count = 4 + ($floor >= 3 ? 1 : 0);
        for ($i = 0; $i < $count; $i++) {
            $center = new Hex($i * $gap, 0);
            $tiles = array_map(fn (Hex $h) => $h->key(), $center->within($radius));
            $this->rooms[] = ['center' => $center->key(), 'tiles' => $tiles, 'entry' => (new Hex($i * $gap - $radius, 0))->key(), 'kind' => $i === 0 ? 'start' : ($i === $count - 1 ? 'boss' : 'fight')];
            foreach ($tiles as $t) {
                $this->tiles[$t] = true;
            }
            if ($i < $count - 1) {
                for ($q = $radius + 1; $q < $gap - $radius; $q++) {
                    $key = (new Hex($i * $gap + $q, 0))->key();
                    $this->tiles[$key] = true;
                    if ($q === $radius + 1) {
                        $this->doors[$key] = $i;
                    }
                }
            }
        }
        $this->stairs = $this->rooms[$count - 1]['center'];
        foreach ($this->rooms as $i => $room) {
            if ($room['kind'] === 'fight') {
                $this->pillarsFor($i);
            }
        }
    }

    public function standable(string $key): bool
    {
        return isset($this->tiles[$key]) && ! isset($this->pillars[$key]);
    }

    /** The room a tile is in, or null in a corridor. */
    public function roomOf(string $key): ?int
    {
        foreach ($this->rooms as $i => $room) {
            if (in_array($key, $room['tiles'], true)) {
                return $i;
            }
        }

        return null;
    }

    /** @return list<string> tiles for a party to start on: round the first room's centre */
    public function startTiles(int $n): array
    {
        $center = Hex::fromKey($this->rooms[0]['center']);

        return array_slice(array_map(fn (Hex $h) => $h->key(), [$center, ...$center->ring(1)]), 0, max(1, $n));
    }

    /**
     * Where a room's monsters stand: open tiles at least three from the way in, spread by the floor's own dice.
     *
     * @return list<string>
     */
    public function spots(int $room, int $count): array
    {
        $r = $this->rooms[$room];
        $entry = Hex::fromKey($r['entry']);
        $open = array_values(array_filter($r['tiles'], fn (string $t) => ! isset($this->pillars[$t]) && Hex::fromKey($t)->distanceTo($entry) >= 3));
        $rand = $this->rand($room * 31 + 5);
        $out = [];
        while ($open !== [] && count($out) < $count) {
            $pick = $rand(count($open));
            $out[] = $open[$pick];
            array_splice($open, $pick, 1);
        }

        return $out;
    }

    /** A seeded pick of 0 to n-1 for the k-th thing in a room (which monster stands where). */
    public function dice(int $room, int $k, int $n): int
    {
        return ($this->rand($room * 101 + $k + 7))($n);
    }

    /** Add pillars a few at a time, keeping every open tile of the room reachable from its entry. */
    private function pillarsFor(int $i): void
    {
        $room = $this->rooms[$i];
        $rand = $this->rand($i * 17 + 3);
        $want = 3 + $rand(3);
        $center = Hex::fromKey($room['center']);
        for ($tries = 0; $tries < 40 && $want > 0; $tries++) {
            $tile = $room['tiles'][$rand(count($room['tiles']))];
            $h = Hex::fromKey($tile);
            if ($h->r === 0 || $h->distanceTo($center) === 0 || isset($this->pillars[$tile])) {
                continue;   // the middle row stays open: a way through, and the stairs
            }
            $this->pillars[$tile] = true;
            if ($this->connected($i)) {
                $want--;
            } else {
                unset($this->pillars[$tile]);
            }
        }
    }

    private function connected(int $i): bool
    {
        $room = $this->rooms[$i];
        $open = array_filter($room['tiles'], fn (string $t) => ! isset($this->pillars[$t]));
        $seen = [$room['entry'] => true];
        $queue = [Hex::fromKey($room['entry'])];
        for ($n = 0; $n < count($queue); $n++) {
            foreach ($queue[$n]->neighbors() as $next) {
                $k = $next->key();
                if (! isset($seen[$k]) && in_array($k, $open, true)) {
                    $seen[$k] = true;
                    $queue[] = $next;
                }
            }
        }

        return count($seen) === count($open);
    }

    /** @return \Closure(int): int a tiny seeded dice: `$rand(n)` is 0 to n-1 */
    private function rand(int $salt): \Closure
    {
        $state = (($this->seed + $salt * 2654435761) & 0xFFFFFFFF) ?: 0x9E3779B9;

        // xorshift32: small, and nothing here needs more
        return function (int $n) use (&$state): int {
            $state ^= ($state << 13) & 0xFFFFFFFF;
            $state ^= $state >> 17;
            $state ^= ($state << 5) & 0xFFFFFFFF;

            return $state % max(1, $n);
        };
    }
}
