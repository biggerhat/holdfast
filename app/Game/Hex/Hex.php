<?php

namespace App\Game\Hex;

use InvalidArgumentException;

/**
 * A hex in axial coordinates (q, r). Orientation (flat- or pointy-top) is a
 * rendering concern only: every operation here is the same for both.
 */
final readonly class Hex
{
    /** The six neighbour offsets, in a fixed clockwise order starting east. */
    private const DIRECTIONS = [[1, 0], [1, -1], [0, -1], [-1, 0], [-1, 1], [0, 1]];

    public function __construct(public int $q, public int $r) {}

    public static function fromKey(string $key): self
    {
        if (! preg_match('/^(-?\d+),(-?\d+)$/', $key, $m)) {
            throw new InvalidArgumentException("Not a hex key: {$key}");
        }

        return new self((int) $m[1], (int) $m[2]);
    }

    /** Stable string id, used as an array key and in persisted state. */
    public function key(): string
    {
        return $this->q.','.$this->r;
    }

    /** The implied third cube coordinate (q + r + s = 0). */
    public function s(): int
    {
        return -$this->q - $this->r;
    }

    public function equals(self $other): bool
    {
        return $this->q === $other->q && $this->r === $other->r;
    }

    public function add(self $other): self
    {
        return new self($this->q + $other->q, $this->r + $other->r);
    }

    public function subtract(self $other): self
    {
        return new self($this->q - $other->q, $this->r - $other->r);
    }

    public function distanceTo(self $other): int
    {
        $d = $this->subtract($other);

        return intdiv(abs($d->q) + abs($d->r) + abs($d->s()), 2);
    }

    public function neighbor(int $direction): self
    {
        [$dq, $dr] = self::DIRECTIONS[(($direction % 6) + 6) % 6];

        return new self($this->q + $dq, $this->r + $dr);
    }

    /** @return list<self> */
    public function neighbors(): array
    {
        return array_map(fn (int $d) => $this->neighbor($d), range(0, 5));
    }

    /** @return list<self> Hexes exactly $radius away (just this hex for 0). */
    public function ring(int $radius): array
    {
        if ($radius < 0) {
            throw new InvalidArgumentException('Radius cannot be negative.');
        }
        if ($radius === 0) {
            return [$this];
        }

        $hex = new self($this->q - $radius, $this->r + $radius); // start at direction 4 * radius
        $ring = [];
        for ($side = 0; $side < 6; $side++) {
            for ($step = 0; $step < $radius; $step++) {
                $ring[] = $hex;
                $hex = $hex->neighbor($side);
            }
        }

        return $ring;
    }

    /** @return list<self> Every hex within $radius, this one included. */
    public function within(int $radius): array
    {
        $hexes = [];
        for ($q = -$radius; $q <= $radius; $q++) {
            for ($r = max(-$radius, -$q - $radius); $r <= min($radius, -$q + $radius); $r++) {
                $hexes[] = new self($this->q + $q, $this->r + $r);
            }
        }

        return $hexes;
    }

    /**
     * Hexes on the straight line from this hex to $to, both ends included.
     *
     * @return list<self>
     */
    public function lineTo(self $to): array
    {
        $n = $this->distanceTo($to);
        if ($n === 0) {
            return [$this];
        }

        // Nudge off exact edges so ties round the same way every time.
        $a = [$this->q + 1e-6, $this->r + 2e-6, $this->s() - 3e-6];
        $b = [$to->q + 1e-6, $to->r + 2e-6, $to->s() - 3e-6];

        $line = [];
        for ($i = 0; $i <= $n; $i++) {
            $t = $i / $n;
            $line[] = self::round(
                $a[0] + ($b[0] - $a[0]) * $t,
                $a[1] + ($b[1] - $a[1]) * $t,
                $a[2] + ($b[2] - $a[2]) * $t,
            );
        }

        return $line;
    }

    private static function round(float $q, float $r, float $s): self
    {
        $rq = round($q);
        $rr = round($r);
        $rs = round($s);
        $dq = abs($rq - $q);
        $dr = abs($rr - $r);
        $ds = abs($rs - $s);

        if ($dq > $dr && $dq > $ds) {
            $rq = -$rr - $rs;
        } elseif ($dr > $ds) {
            $rr = -$rq - $rs;
        }

        return new self((int) $rq, (int) $rr);
    }
}
