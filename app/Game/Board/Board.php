<?php

namespace App\Game\Board;

use App\Game\Hex\Hex;
use App\Game\Hex\HexGrid;
use InvalidArgumentException;

/**
 * Which tiles exist, who owns each, and which cannot be claimed.
 * Ownership is separate from occupancy: a tile can belong to a player who is not standing on it.
 * A null owner means neutral.
 */
final class Board
{
    /** @var array<string, int|null> hex key => owning player id (null = neutral) */
    private array $owners = [];

    /** @var array<string, true> */
    private array $unclaimable = [];

    /** @var array<string, Terrain> only tiles that are not plain */
    private array $terrain = [];

    /** Walls on the edge between two neighbouring tiles. Nothing walks, is pushed or is aimed across one (unless a card says it can). @var array<string, true> */
    private array $walls = [];

    /** Towers and Depots on owned tiles. They only count while the builder still owns the tile.
     *
     * @var array<string, array{owner: int, kind: string}>
     */
    private array $structures = [];

    /** Hidden traps. The server knows them all; only the owner is ever told where.
     *
     * @var array<string, array{owner: int, kind: string}>
     */
    private array $traps = [];

    /** @param  list<Hex>  $unclaimable tiles that can never be owned (and don't count toward the win total) */
    public function __construct(public readonly HexGrid $grid, array $unclaimable = [])
    {
        foreach ($grid->cells() as $hex) {
            $this->owners[$hex->key()] = null;
        }
        foreach ($unclaimable as $hex) {
            $this->assertOnBoard($hex);
            $this->unclaimable[$hex->key()] = true;
        }
    }

    /** Mark a tile as never ownable (impassable terrain, a map feature). Any current owner is removed. */
    public function makeUnclaimable(Hex $hex): void
    {
        $this->assertOnBoard($hex);
        $this->unclaimable[$hex->key()] = true;
        $this->owners[$hex->key()] = null;
    }

    public function setTerrain(Hex $hex, Terrain $terrain): void
    {
        $this->assertOnBoard($hex);
        if ($terrain === Terrain::Plain) {
            unset($this->terrain[$hex->key()]);

            return;
        }
        $this->terrain[$hex->key()] = $terrain;
        if (! $terrain->claimable()) {
            $this->makeUnclaimable($hex);
        }
    }

    /** The key of the edge between two hexes: the same whichever way round they are given. */
    public static function edgeKey(Hex $a, Hex $b): string
    {
        return strcmp($a->key(), $b->key()) <= 0 ? $a->key().'|'.$b->key() : $b->key().'|'.$a->key();
    }

    /** Build a wall on the edge between two neighbouring tiles. */
    public function addWall(Hex $a, Hex $b): void
    {
        $this->assertOnBoard($a);
        $this->assertOnBoard($b);
        if ($a->distanceTo($b) !== 1) {
            throw new InvalidArgumentException('A wall stands between two neighbouring tiles.');
        }
        $this->walls[self::edgeKey($a, $b)] = true;
    }

    public function removeWall(Hex $a, Hex $b): void
    {
        unset($this->walls[self::edgeKey($a, $b)]);
    }

    public function hasWall(Hex $a, Hex $b): bool
    {
        return isset($this->walls[self::edgeKey($a, $b)]);
    }

    /** @return list<string> every wall as an edge key */
    public function walls(): array
    {
        return array_keys($this->walls);
    }

    /** Whether a straight line from $a to $b crosses a wall on the way, hex by hex. */
    public function wallBetween(Hex $a, Hex $b): bool
    {
        if ($this->walls === []) {
            return false;
        }
        $line = $a->lineTo($b);
        for ($i = 1; $i < count($line); $i++) {
            if (isset($this->walls[self::edgeKey($line[$i - 1], $line[$i])])) {
                return true;
            }
        }

        return false;
    }

    public function build(Hex $hex, int $owner, string $kind): void
    {
        $this->assertOnBoard($hex);
        $this->structures[$hex->key()] = ['owner' => $owner, 'kind' => $kind];
    }

    /** The structure standing on this tile and still held by its builder. @return ?array{owner: int, kind: string} */
    public function structureAt(Hex $hex): ?array
    {
        $s = $this->structures[$hex->key()] ?? null;

        return $s !== null && ($this->owners[$hex->key()] ?? null) === $s['owner'] ? $s : null;
    }

    /** The structure on this tile whoever holds it now (it may be dormant). @return ?array{owner: int, kind: string} */
    public function structureStanding(Hex $hex): ?array
    {
        return $this->structures[$hex->key()] ?? null;
    }

    public function removeStructure(Hex $hex): void
    {
        unset($this->structures[$hex->key()]);
    }

    /** @return array<string, array{owner: int, kind: string}> every structure still standing, held or not */
    public function allStructures(): array
    {
        return $this->structures;
    }

    /** @return array<string, array{owner: int, kind: string}> key => structure, only those still held */
    public function structures(): array
    {
        $out = [];
        foreach ($this->structures as $key => $s) {
            if (($this->owners[$key] ?? null) === $s['owner']) {
                $out[$key] = $s;
            }
        }

        return $out;
    }

    public function placeTrap(Hex $hex, int $owner, string $kind): void
    {
        $this->assertOnBoard($hex);
        $this->traps[$hex->key()] = ['owner' => $owner, 'kind' => $kind];
    }

    /** @return ?array{owner: int, kind: string} */
    public function trapAt(Hex $hex): ?array
    {
        return $this->traps[$hex->key()] ?? null;
    }

    public function removeTrap(Hex $hex): void
    {
        unset($this->traps[$hex->key()]);
    }

    /** @return array<string, array{owner: int, kind: string}> every trap: for the server's own use, never sent to a player */
    public function allTraps(): array
    {
        return $this->traps;
    }

    /** @return array<string, string> hex key => kind, for the traps $player set */
    public function trapsOf(int $player): array
    {
        $mine = [];
        foreach ($this->traps as $key => $trap) {
            if ($trap['owner'] === $player) {
                $mine[$key] = $trap['kind'];
            }
        }

        return $mine;
    }

    public function terrainAt(Hex $hex): Terrain
    {
        return $this->terrain[$hex->key()] ?? Terrain::Plain;
    }

    /** @return list<Hex> */
    public function tilesOf(Terrain $terrain): array
    {
        return array_values(array_map(Hex::fromKey(...), array_keys(array_filter($this->terrain, fn (Terrain $t) => $t === $terrain))));
    }

    /** Whether a Champion could ever stand here. */
    public function isPassable(Hex $hex): bool
    {
        return $this->grid->contains($hex) && $this->terrainAt($hex)->passable();
    }

    public function isClaimable(Hex $hex): bool
    {
        return $this->grid->contains($hex) && ! isset($this->unclaimable[$hex->key()]);
    }

    public function claimableCount(): int
    {
        return $this->grid->size() - count($this->unclaimable);
    }

    public function ownerOf(Hex $hex): ?int
    {
        $this->assertOnBoard($hex);

        return $this->owners[$hex->key()];
    }

    /** Make $player the owner, whoever held it before. Returns false if the tile can't be claimed. */
    public function claim(Hex $hex, int $player): bool
    {
        $this->assertOnBoard($hex);
        if (! $this->isClaimable($hex)) {
            return false;
        }
        $this->owners[$hex->key()] = $player;

        return true;
    }

    /** Make the tile neutral. */
    public function neutralize(Hex $hex): void
    {
        $this->assertOnBoard($hex);
        $this->owners[$hex->key()] = null;
    }

    /**
     * Take the tile for $player only if somebody else owns it (neutral tiles are left alone).
     * Returns whether it changed hands.
     */
    public function flip(Hex $hex, int $player): bool
    {
        $owner = $this->ownerOf($hex);
        if ($owner === null || $owner === $player) {
            return false;
        }
        $this->owners[$hex->key()] = $player;

        return true;
    }

    /**
     * Apply claim / neutralize / flip to every on-board neighbour of $center.
     *
     * @param  'claim'|'neutralize'|'flip'  $effect
     * @return list<Hex> the tiles that actually changed
     */
    public function applyToAdjacent(Hex $center, string $effect, ?int $player = null, ?\Closure $allowed = null): array
    {
        $changed = [];
        foreach ($this->grid->neighbors($center) as $hex) {
            if ($allowed !== null && ! $allowed($hex)) {
                continue;
            }
            $before = $this->owners[$hex->key()];
            match ($effect) {
                'claim' => $this->claim($hex, $player ?? throw new InvalidArgumentException('claim needs a player')),
                'flip' => $this->flip($hex, $player ?? throw new InvalidArgumentException('flip needs a player')),
                'neutralize' => $this->neutralize($hex),
                default => throw new InvalidArgumentException("Unknown tile effect: {$effect}"),
            };
            if ($this->owners[$hex->key()] !== $before) {
                $changed[] = $hex;
            }
        }

        return $changed;
    }

    public function countOwnedBy(int $player): int
    {
        return count(array_filter($this->owners, fn ($o) => $o === $player));
    }

    /** @return list<Hex> */
    public function ownedBy(int $player): array
    {
        $hexes = [];
        foreach ($this->owners as $key => $owner) {
            if ($owner === $player) {
                $hexes[] = Hex::fromKey($key);
            }
        }

        return $hexes;
    }

    /** @return array{owners: array<string, int|null>, unclaimable: list<string>, terrain: array<string, string>} */
    public function toArray(): array
    {
        return ['owners' => $this->owners, 'unclaimable' => array_keys($this->unclaimable), 'terrain' => array_map(fn (Terrain $t) => $t->value, $this->terrain), 'traps' => $this->traps, 'structures' => $this->structures, 'walls' => array_keys($this->walls)];
    }

    /** @param  array{owners: array<string, int|null>, unclaimable: list<string>, terrain?: array<string, string>, traps?: array<string, array{owner: int, kind: string}>, walls?: list<string>}  $data */
    public static function fromArray(HexGrid $grid, array $data): self
    {
        $board = new self($grid, array_map(Hex::fromKey(...), $data['unclaimable']));
        $board->traps = $data['traps'] ?? [];
        $board->structures = $data['structures'] ?? [];
        foreach ($data['walls'] ?? [] as $edge) {
            $board->walls[$edge] = true;
        }
        foreach ($data['terrain'] ?? [] as $key => $name) {
            $board->terrain[$key] = Terrain::from($name);
        }
        foreach ($data['owners'] as $key => $owner) {
            $board->owners[$key] = $owner;
        }

        return $board;
    }

    private function assertOnBoard(Hex $hex): void
    {
        if (! $this->grid->contains($hex)) {
            throw new InvalidArgumentException("Hex {$hex->key()} is not on the board.");
        }
    }
}
