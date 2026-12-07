<?php

namespace App\Game\Hex;

use Closure;
use InvalidArgumentException;

/** The set of hexes a board is made of, and the spatial queries over it. */
final class HexGrid
{
    /** @var array<string, Hex> */
    private array $cells = [];

    /** @param  iterable<Hex>  $hexes */
    public function __construct(iterable $hexes)
    {
        foreach ($hexes as $hex) {
            $this->cells[$hex->key()] = $hex;
        }
    }

    /** A regular hexagonal board: 37 hexes at radius 3, 61 at 4, 91 at 5. */
    public static function hexagon(int $radius): self
    {
        if ($radius < 0) {
            throw new InvalidArgumentException('Radius cannot be negative.');
        }

        return new self((new Hex(0, 0))->within($radius));
    }

    /** @param  list<string>  $keys hex keys such as "1,-2" */
    public static function fromKeys(array $keys): self
    {
        return new self(array_map(Hex::fromKey(...), $keys));
    }

    public function size(): int
    {
        return count($this->cells);
    }

    public function contains(Hex $hex): bool
    {
        return isset($this->cells[$hex->key()]);
    }

    /** @return list<Hex> */
    public function cells(): array
    {
        return array_values($this->cells);
    }

    /** @return list<Hex> Neighbours that are on the board. */
    public function neighbors(Hex $hex): array
    {
        return array_values(array_filter($hex->neighbors(), $this->contains(...)));
    }

    /** @return list<Hex> Board hexes within $range of $from, excluding $from. */
    public function inRange(Hex $from, int $range): array
    {
        return array_values(array_filter(
            $from->within($range),
            fn (Hex $h) => $this->contains($h) && ! $h->equals($from),
        ));
    }

    /**
     * Hexes reachable in at most $budget movement, with the cheapest cost to each.
     * A hex is entered only if $canEnter allows it; $cost gives the price of entering
     * (default 1). The origin is not included.
     *
     * @param  (Closure(Hex): bool)|null  $canEnter
     * @param  (Closure(Hex): int)|null  $cost
     * @param  (Closure(Hex, Hex): bool)|null  $canCross  whether the step from the first hex to the second is allowed (walls)
     * @return array<string, int> hex key => cost
     */
    public function reachable(Hex $from, int $budget, ?Closure $canEnter = null, ?Closure $cost = null, ?Closure $canCross = null): array
    {
        $best = [$from->key() => 0];
        $frontier = [[$from, 0]];

        while ($frontier) {
            usort($frontier, fn ($a, $b) => $a[1] <=> $b[1]);
            [$hex, $spent] = array_shift($frontier);
            if ($spent > ($best[$hex->key()] ?? PHP_INT_MAX)) {
                continue;
            }

            foreach ($this->neighbors($hex) as $next) {
                if ($canEnter && ! $canEnter($next)) {
                    continue;
                }
                if ($canCross && ! $canCross($hex, $next)) {
                    continue;
                }
                $total = $spent + ($cost ? $cost($next, $hex) : 1);
                if ($total > $budget || $total >= ($best[$next->key()] ?? PHP_INT_MAX)) {
                    continue;
                }
                $best[$next->key()] = $total;
                $frontier[] = [$next, $total];
            }
        }

        unset($best[$from->key()]);

        return $best;
    }

    /**
     * Whether $from can see $to. Hexes strictly between them must not be blocked.
     * The two ends themselves never block (you can shoot at a mountain's occupant).
     *
     * @param  Closure(Hex): bool  $blocks
     */
    public function hasLineOfSight(Hex $from, Hex $to, Closure $blocks): bool
    {
        $line = $from->lineTo($to);
        foreach (array_slice($line, 1, -1) as $between) {
            if ($blocks($between)) {
                return false;
            }
        }

        return true;
    }
}
