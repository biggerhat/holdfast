<?php

namespace App\Game\Board;

use App\Game\Hex\Hex;
use App\Game\Hex\HexGrid;
use InvalidArgumentException;

/**
 * The part of a board that any hex game needs: which tiles exist, what they are made of, and the walls on their edges.
 * It knows nothing of players, ownership or cards. A game adds its own state by extending it (Holdfast: {@see Board}).
 */
class HexMap
{
    /** @var array<string, Terrain> only tiles that are not plain */
    protected array $terrain = [];

    /** Walls on the edge between two neighbouring tiles. Nothing walks, is pushed or is aimed across one (unless a card says it can). @var array<string, true> */
    protected array $walls = [];

    public function __construct(public readonly HexGrid $grid) {}

    public function setTerrain(Hex $hex, Terrain $terrain): void
    {
        $this->assertOnBoard($hex);
        if ($terrain === Terrain::Plain) {
            unset($this->terrain[$hex->key()]);

            return;
        }
        $this->terrain[$hex->key()] = $terrain;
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

    public function terrainAt(Hex $hex): Terrain
    {
        return $this->terrain[$hex->key()] ?? Terrain::Plain;
    }

    /** @return list<Hex> */
    public function tilesOf(Terrain $terrain): array
    {
        return array_values(array_map(Hex::fromKey(...), array_keys(array_filter($this->terrain, fn (Terrain $t) => $t === $terrain))));
    }

    /** Whether anything could ever stand here. */
    public function isPassable(Hex $hex): bool
    {
        return $this->grid->contains($hex) && $this->terrainAt($hex)->passable();
    }

    /** @return array{terrain: array<string, string>, walls: list<string>} */
    public function mapToArray(): array
    {
        return ['terrain' => array_map(fn (Terrain $t) => $t->value, $this->terrain), 'walls' => array_keys($this->walls)];
    }

    /** @param  array{terrain?: array<string, string>, walls?: list<string>}  $data */
    protected function loadMap(array $data): void
    {
        foreach ($data['walls'] ?? [] as $edge) {
            $this->walls[$edge] = true;
        }
        foreach ($data['terrain'] ?? [] as $key => $name) {
            $this->terrain[$key] = Terrain::from($name);
        }
    }

    protected function assertOnBoard(Hex $hex): void
    {
        if (! $this->grid->contains($hex)) {
            throw new InvalidArgumentException("Hex {$hex->key()} is not on the board.");
        }
    }

    /**
     * Every tile as the pages draw it.
     *
     * @return list<array{key: string, q: int, r: int, terrain: string}>
     */
    public function cellList(): array
    {
        return array_map(fn (Hex $hex) => ['key' => $hex->key(), 'q' => $hex->q, 'r' => $hex->r, 'terrain' => $this->terrainAt($hex)->value], $this->grid->cells());
    }
}
