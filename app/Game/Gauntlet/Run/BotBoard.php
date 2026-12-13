<?php

namespace App\Game\Gauntlet\Run;

use App\Game\Board\HexMap;
use App\Game\Gauntlet\Battle\Arena;
use App\Game\Gauntlet\UnitRegistry;
use App\Game\Hex\Hex;

/**
 * The board of a made-up opponent for a round: a pure function of the run's seed and the round, so a run can always
 * be replayed. It stands in for a ghost (a saved board of a real player) when none is saved for the round.
 *
 * The strength of the board is set first (`target`, in the same measure as `Rules::power`, rising evenly with the round)
 * and the units are then chosen to reach it: a full board of cheap units, whose weakest unit is moved up a tier, or a
 * star, one step at a time until the target is met. So the curve is smooth, with none of the cliffs that "two stars
 * from round 7" or "tier 4 from round 15" gives, and the difficulty is one number (`POWER_PER_ROUND_PCT`).
 */
final class BotBoard
{
    /** The share of a shop slot, in percent, a tier needs before opponents use it. */
    private const REAL_CHANCE = 15;

    /** An opponent is a level higher (a unit more, a better shop) every this many rounds. */
    private const LEVEL_EVERY = 3;

    /** The top level an opponent reaches: the last level of the shop is for players. */
    private const MAX_LEVEL = 8;

    /** The power of the opponent in round 0, and what it gains every round (in hundredths). */
    private const POWER_BASE = 2;

    public const POWER_PER_ROUND_PCT = 290;

    /** How far past the target one upgrade may take a board. */
    private const OVERSHOOT = 3;

    /** The power the opponent of a round is built to have. */
    public static function target(int $round, int $scalePct = 100): int
    {
        return intdiv((self::POWER_BASE + intdiv($round * self::POWER_PER_ROUND_PCT, 100)) * $scalePct, 100);
    }

    /** @return array{label: string, units: list<array{unit: string, hex: string, star: int}>, walls: list<string>} */
    public static function build(int $seed, int $round, UnitRegistry $registry, int $scalePct = 100): array
    {
        $key = $round * 100;
        $level = min(self::MAX_LEVEL, Rules::START_LEVEL + intdiv($round, self::LEVEL_EVERY));
        $topTier = 1;
        foreach (Rules::SHOP_ODDS[$level] as $i => $chance) {
            // a tier a player could only just reach (a trickle of the shop) is not one an opponent fields yet
            if ($chance >= self::REAL_CHANCE) {
                $topTier = $i + 1;
            }
        }
        $all = array_values(array_filter($registry->units(), fn (array $u) => $u['tier'] <= $topTier)) ?: array_values($registry->units());
        $themes = array_values(array_unique(array_column($all, 'theme')));
        sort($themes);
        $theme = $themes[Rand::draw($seed, $key, count($themes))];
        $own = array_values(array_filter($all, fn (array $u) => $u['theme'] === $theme));
        $tierOf = fn (string $unit) => $registry->unit($unit)['tier'];

        // a full board of the cheapest units there are, leaning toward the opponent's theme. Like a player's, it fields different
        // units (copies merge into stars instead): a unit it already has is taken again only when nothing else of that tier is left
        $cheapest = min(array_column($all, 'tier'));
        $picks = [];
        $fresh = function (array $list, array $picks): array {
            $used = array_count_values(array_column($picks, 'unit'));
            for ($cap = 1; $cap <= 8; $cap++) {
                $left = array_values(array_filter($list, fn (array $u) => ($used[$u['id']] ?? 0) < $cap));
                if ($left !== []) {
                    return $left;
                }
            }

            return $list;
        };
        for ($i = 0; $i < $level; $i++) {
            $tierOne = fn (array $list) => array_values(array_filter($list, fn (array $u) => $u['tier'] === $cheapest));
            $leaning = Rand::draw($seed, $key + 20 + $i, 100) < 60 ? $fresh($tierOne($own), $picks) : [];
            // the theme's own units are preferred only while it still has one the board does not field
            $usedIds = array_column($picks, 'unit');
            $from = array_values(array_filter($leaning, fn (array $u) => ! in_array($u['id'], $usedIds, true))) ?: $fresh($tierOne($all), $picks);
            $picks[] = ['unit' => $from[Rand::draw($seed, $key + 40 + $i, count($from))]['id'], 'star' => 1];
        }

        // then raise the weakest unit a step at a time (a tier, or a star at the top tier) until the target is reached
        $target = self::target($round, $scalePct);
        $power = function () use (&$picks, $tierOf) {
            return Rules::power($picks, $tierOf);
        };
        for ($step = 0; $power() < $target && $step < 200; $step++) {
            $order = array_keys($picks);
            usort($order, fn (int $x, int $y) => [Rules::power([$picks[$x]], $tierOf), $x] <=> [Rules::power([$picks[$y]], $tierOf), $y]);
            $moved = false;
            foreach ($order as $i) {
                $unit = $picks[$i];
                $tier = $tierOf($unit['unit']);
                if ($tier < $topTier) {
                    $others = $picks;
                    unset($others[$i]);
                    $usedIds = array_column($others, 'unit');
                    $up = fn (array $list) => array_values(array_filter($list, fn (array $u) => $u['tier'] === $tier + 1 && ! in_array($u['id'], $usedIds, true)));
                    $next = $up($own) ?: $up($all) ?: array_values(array_filter($all, fn (array $u) => $u['tier'] === $tier + 1));
                    if ($next === []) {
                        continue;
                    }
                    $gain = Rules::copies($unit['star']);
                    if ($power() + $gain <= $target + self::OVERSHOOT) {
                        $picks[$i] = ['unit' => $next[Rand::draw($seed, $key + 60 + $step, count($next))]['id'], 'star' => $unit['star']];
                        $moved = true;
                        break;
                    }
                } elseif ($unit['star'] < 3) {
                    $gain = $tier * (Rules::copies($unit['star'] + 1) - Rules::copies($unit['star']));
                    if ($power() + $gain <= $target + self::OVERSHOOT) {
                        $picks[$i]['star']++;
                        $moved = true;
                        break;
                    }
                }
            }
            if (! $moved) {
                break;
            }
        }

        // melee in front, the long-ranged behind them, the most expensive first within each
        usort($picks, function (array $x, array $y) use ($registry) {
            $a = $registry->unit($x['unit']);
            $b = $registry->unit($y['unit']);

            return [$a['stats']['range'], -$a['tier'], $a['id']] <=> [$b['stats']['range'], -$b['tier'], $b['id']];
        });
        $zone = Arena::zone('b');
        $units = [];
        foreach ($picks as $i => $pick) {
            $units[] = ['unit' => $pick['unit'], 'hex' => $zone[$i]->key(), 'star' => $pick['star']];
        }

        $units = self::equip($units, $seed, $round, $key, $scalePct);

        return ['label' => (Picks::default()->find('commanders', $theme)['name'] ?? ucfirst($theme)).' squad', 'units' => $units, 'walls' => []];
    }

    /**
     * Gear for a made-up board: one slot at a time across the units (weapons first), about as many items as a player has had
     * drop by then: the boss drops of every boss round passed, and a knockout or two later in the run.
     *
     * @param  list<array{unit: string, hex: string, star: int}>  $units
     * @return list<array<string, mixed>>
     */
    private static function equip(array $units, int $seed, int $round, int $key, int $scale): array
    {
        $bosses = intdiv($round - 1, Rules::BOSS_EVERY);
        $count = intdiv(($bosses * Rules::BOSS_DROPS + intdiv(max(0, $round - 8), 6) * Rules::KNOCKOUT_DROPS) * $scale, 100);
        $count = min($count, count($units) * count(Items::SLOTS));
        for ($n = 0; $n < $count && $units !== []; $n++) {
            $i = $n % count($units);
            $slot = Items::SLOTS[intdiv($n, count($units))];
            $of = array_values(array_filter(Items::default()->all(), fn (array $item) => $item['slot'] === $slot));
            $units[$i]['items'][$slot] = $of[Rand::draw($seed, $key + 500 + $n, count($of))]['id'];
        }

        return $units;
    }

    /**
     * The walls a boss puts across its half: this many different edges between its tiles, the same for the same seed and round.
     *
     * @return list<string>
     */
    public static function bossWalls(int $seed, int $round, int $count): array
    {
        $zone = array_map(fn (Hex $h) => $h->key(), Arena::zone('b'));
        $edges = [];
        foreach (Arena::zone('b') as $hex) {
            foreach (range(0, 5) as $dir) {
                $next = $hex->neighbor($dir);
                if (in_array($next->key(), $zone, true)) {
                    $edges[HexMap::edgeKey($hex, $next)] = true;
                }
            }
        }
        $edges = array_keys($edges);
        sort($edges);
        $out = [];
        for ($i = 0; $i < $count && $edges !== []; $i++) {
            $at = Rand::draw($seed, $round * 100 + 200 + $i, count($edges));
            $out[] = $edges[$at];
            array_splice($edges, $at, 1);
        }

        return $out;
    }
}
