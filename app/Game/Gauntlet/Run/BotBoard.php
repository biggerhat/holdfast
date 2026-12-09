<?php

namespace App\Game\Gauntlet\Run;

use App\Game\Board\HexMap;
use App\Game\Gauntlet\Battle\Arena;
use App\Game\Gauntlet\UnitRegistry;
use App\Game\Hex\Hex;

/**
 * The board of a made-up opponent for a round: a pure function of the run's seed and the round, so a run can always
 * be replayed. It stands in for a ghost (a saved board of a real player) until one exists.
 *
 * Opponents grow with the round the way a player would: more units, higher tiers, a few starred units, a leaning
 * toward one Commander's theme, and a wall or two once walls are allowed.
 */
final class BotBoard
{
    /** The share of a shop slot, in percent, a tier needs before opponents use it. */
    private const REAL_CHANCE = 15;

    /** An opponent is a level higher (a unit more, a better shop) every this many rounds. */
    private const LEVEL_EVERY = 3;

    /** The top level an opponent reaches: the last level of the shop is for players. */
    private const MAX_LEVEL = 8;

    /** The first round with a two-star unit, and then one more that often. */
    private const TWO_STAR_FROM = 7;

    private const TWO_STAR_EVERY = 8;

    /** One three-star unit for every this many rounds. */
    private const THREE_STAR_EVERY = 24;

    /** @return array{label: string, units: list<array{unit: string, hex: string, star: int}>, walls: list<string>} */
    public static function build(int $seed, int $round, UnitRegistry $registry): array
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
        // fewer, stronger units carry a starred unit: each star-up is worth the slots it replaces
        $stars = array_merge(array_fill(0, intdiv($round, self::THREE_STAR_EVERY), 3), array_fill(0, max(0, intdiv($round - self::TWO_STAR_FROM + self::TWO_STAR_EVERY, self::TWO_STAR_EVERY)), 2));
        $slots = max(1, $level - count($stars));

        $picks = [];
        foreach ($stars as $i => $star) {
            $pool = $i % 2 === 0 && $own ? $own : $all;
            $picks[] = ['unit' => self::strongest($pool, $seed, $key + 1 + $i)['id'], 'star' => $star];
        }
        for ($i = 0; $i < $slots; $i++) {
            $fromTheme = $own && Rand::draw($seed, $key + 20 + $i, 100) < 60;
            $pool = $fromTheme ? $own : $all;
            $picks[] = ['unit' => $pool[Rand::draw($seed, $key + 40 + $i, count($pool))]['id'], 'star' => 1];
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

        return ['label' => ucfirst($theme).' squad', 'units' => $units, 'walls' => self::walls($seed, $round, $key)];
    }

    /** @param  list<array<string, mixed>>  $pool */
    private static function strongest(array $pool, int $seed, int $n): array
    {
        $top = max(array_column($pool, 'tier'));
        $best = array_values(array_filter($pool, fn (array $u) => $u['tier'] === $top));

        return $best[Rand::draw($seed, $n, count($best))];
    }

    /** @return list<string> */
    private static function walls(int $seed, int $round, int $key): array
    {
        $allowed = Rules::wallsAllowed($round);
        if ($allowed === 0 || Rand::draw($seed, $key + 90, 2) === 0) {
            return [];
        }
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

        return [$edges[Rand::draw($seed, $key + 91, count($edges))]];
    }
}
