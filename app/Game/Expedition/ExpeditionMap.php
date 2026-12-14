<?php

namespace App\Game\Expedition;

use App\Game\Gauntlet\Run\Rand;

/**
 * The branching way through an Expedition, drawn from the seed: rows of three or four places, each joined to its
 * neighbours in the row above, the first row all fights, the last a rest, and the boss above them all.
 */
final class ExpeditionMap
{
    /**
     * @param  array<string, mixed>  $rules
     * @return array{nodes: list<array{id: int, row: int, col: int, kind: string}>, edges: list<array{0: int, 1: int}>}
     */
    public static function generate(int $seed, array $rules): array
    {
        $floors = (int) $rules['floors'];
        $weights = $rules['node_weights'];
        $nodes = [];
        $rows = [];
        for ($row = 0; $row < $floors; $row++) {
            $cols = [0, 1, 2, 3];
            $drop = Rand::draw($seed, 5000 + $row, 5);   // 4 means keep all four
            if ($drop < 4) {
                array_splice($cols, $drop, 1);
            }
            foreach ($cols as $c) {
                $kind = match (true) {
                    $row === 0 => 'fight',
                    $row === $floors - 1 => 'rest',
                    default => self::pick($seed, 6000 + $row * 10 + $c, $weights, $row >= (int) $rules['elite_from']),
                };
                $nodes[] = ['id' => count($nodes), 'row' => $row, 'col' => $c, 'kind' => $kind];
                $rows[$row][] = count($nodes) - 1;
            }
        }
        $boss = count($nodes);
        $nodes[] = ['id' => $boss, 'row' => $floors, 'col' => 1, 'kind' => 'boss'];
        $edges = [];
        for ($row = 0; $row < $floors - 1; $row++) {
            $into = [];
            foreach ($rows[$row] as $a) {
                $out = 0;
                foreach ($rows[$row + 1] as $b) {
                    if (abs($nodes[$a]['col'] - $nodes[$b]['col']) <= 1) {
                        $edges[] = [$a, $b];
                        $into[$b] = true;
                        $out++;
                    }
                }
                if ($out === 0) {   // no neighbour above: join the nearest
                    $near = $rows[$row + 1];
                    usort($near, fn (int $x, int $y) => abs($nodes[$x]['col'] - $nodes[$a]['col']) <=> abs($nodes[$y]['col'] - $nodes[$a]['col']));
                    $edges[] = [$a, $near[0]];
                    $into[$near[0]] = true;
                }
            }
            foreach ($rows[$row + 1] as $b) {
                if (! isset($into[$b])) {
                    $below = $rows[$row];
                    usort($below, fn (int $x, int $y) => abs($nodes[$x]['col'] - $nodes[$b]['col']) <=> abs($nodes[$y]['col'] - $nodes[$b]['col']));
                    $edges[] = [$below[0], $b];
                }
            }
        }
        foreach ($rows[$floors - 1] as $a) {
            $edges[] = [$a, $boss];
        }

        return ['nodes' => $nodes, 'edges' => $edges];
    }

    /** @param  array<string, int>  $weights */
    private static function pick(int $seed, int $n, array $weights, bool $elites): string
    {
        if (! $elites) {
            unset($weights['elite']);
        }
        $roll = Rand::draw($seed, $n, array_sum($weights));
        foreach ($weights as $kind => $w) {
            if ($roll < $w) {
                return $kind;
            }
            $roll -= $w;
        }

        return 'fight';
    }
}
