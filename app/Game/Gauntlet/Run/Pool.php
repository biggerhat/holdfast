<?php

namespace App\Game\Gauntlet\Run;

use App\Game\Gauntlet\UnitRegistry;

/** The copies of each unit still to be had. Units in a shop, on a board or on a bench are out of the pool. */
final class Pool
{
    /** @param  array<string, int>  $left unit id => copies remaining */
    private function __construct(private array $left, private readonly UnitRegistry $registry) {}

    public static function full(UnitRegistry $registry): self
    {
        $left = [];
        foreach ($registry->units() as $id => $unit) {
            $left[$id] = Rules::POOL_COPIES[$unit['tier']];
        }

        return new self($left, $registry);
    }

    /** @param  array<string, int>  $left */
    public static function fromArray(array $left, UnitRegistry $registry): self
    {
        return new self($left, $registry);
    }

    /** @return array<string, int> */
    public function toArray(): array
    {
        return $this->left;
    }

    public function left(string $unit): int
    {
        return $this->left[$unit] ?? 0;
    }

    /** Take up to $copies out of the pool; returns how many were really there. */
    public function take(string $unit, int $copies = 1): int
    {
        $taken = min($copies, $this->left($unit));
        $this->left[$unit] = $this->left($unit) - $taken;

        return $taken;
    }

    /** Put copies back (never more than the pool started with). */
    public function give(string $unit, int $copies = 1): void
    {
        $cap = Rules::POOL_COPIES[$this->registry->unit($unit)['tier']];
        $this->left[$unit] = min($cap, $this->left($unit) + $copies);
    }

    /**
     * The unit ids of a tier that still have copies, with how many.
     *
     * @return array<string, int>
     */
    public function available(int $tier): array
    {
        $out = [];
        foreach ($this->left as $id => $copies) {
            if ($copies > 0 && $this->registry->unit($id)['tier'] === $tier) {
                $out[$id] = $copies;
            }
        }

        return $out;
    }
}
