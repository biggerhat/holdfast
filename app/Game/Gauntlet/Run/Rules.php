<?php

namespace App\Game\Gauntlet\Run;

/** The numbers of a run: the economy, the shop and how hard the fights hit. Change them here and nowhere else. */
final class Rules
{
    public const START_HP = 40;

    public const START_GOLD = 5;

    public const START_LEVEL = 2;

    public const MAX_LEVEL = 9;

    public const MAX_ROUNDS = 30;

    /** Every this many rounds the opponent is a boss, and beating it pays a relic. */
    public const BOSS_EVERY = 5;

    /** Relics on offer after a boss, and the gold taken instead of any. */
    public const RELIC_CHOICES = 3;

    public const RELIC_SKIP_GOLD = 5;

    /** A boss gets this much of its strengths (in percent) at the first boss round, and this much more at each later one. */
    public const BOSS_BASE_PCT = 100;

    public const BOSS_STEP_PCT = 8;

    /** A boss's beast is one star until this round and two from it (it already leads the round's board: three stars ran away with the fight). */
    public const BEAST_TWO_STARS = 30;

    /** The beast leads its board: on top of the boss's strengths it has this much more health and attack (percent). */
    public const BEAST_BONUS_PCT = 45;

    /** How many stars a boss's beast has in a round. */
    public static function beastStar(int $round): int
    {
        return $round >= self::BEAST_TWO_STARS ? 2 : 1;
    }

    /**
     * @param  array<string, int>  $bonus
     * @return array<string, int> a boss's `bonus` as it stands in this round (the later the boss, the more of it), with
     *                            BEAST_BONUS_PCT more health and attack for its beast
     */
    public static function bossBonus(array $bonus, int $round, bool $beast = false): array
    {
        $percent = self::BOSS_BASE_PCT + self::BOSS_STEP_PCT * (intdiv($round, self::BOSS_EVERY) - 1);
        $out = array_map(fn (int $amount) => intdiv($amount * $percent, 100), $bonus);
        if ($beast) {
            foreach (['hp_pct', 'attack_pct'] as $key) {
                $out[$key] = ($out[$key] ?? 0) + self::BEAST_BONUS_PCT;
            }
        }

        return $out;
    }

    /** The rounds that open with a choice of three augments (never a boss round). */
    public const AUGMENT_ROUNDS = [2, 7, 12, 17];

    public static function isAugmentRound(int $round): bool
    {
        return in_array($round, self::AUGMENT_ROUNDS, true);
    }

    public static function isBoss(int $round): bool
    {
        return $round % self::BOSS_EVERY === 0;
    }

    /** From this round on, every this many rounds the camp meets someone before the shop opens (rounds 3, 8, 13...). */
    public const EVENT_EVERY = 5;

    public const EVENT_FROM = 3;

    public static function isEventRound(int $round): bool
    {
        return $round >= self::EVENT_FROM && ($round - self::EVENT_FROM) % self::EVENT_EVERY === 0;
    }

    public const SHOP_SIZE = 5;

    /** Items are not sold: a boss beaten drops this many, a rival knocked out this many. How many may be kept unworn, and what selling one pays. */
    public const BOSS_DROPS = 2;

    public const KNOCKOUT_DROPS = 1;

    public const STASH_SIZE = 6;

    public const ITEM_SELL = 1;

    public const BENCH_SIZE = 9;

    /** Units past the level's limit that may stand on the board between fights (to shop and compare): a fight needs them gone. */
    public const BOARD_OVERFLOW = 3;

    public const REROLL_COST = 2;

    public const XP_COST = 4;

    public const XP_BOUGHT = 4;

    /** Experience every round gives on its own. */
    public const XP_PER_ROUND = 2;

    public const BASE_INCOME = 5;

    public const INTEREST_PER = 10;

    public const MAX_INTEREST = 5;

    /** Experience needed to climb from the level (the key) to the next. */
    public const XP_TO_LEVEL = [2 => 2, 3 => 6, 4 => 10, 5 => 20, 6 => 36, 7 => 48, 8 => 80];

    /** Copies of each unit in the pool, by tier: the pool of a table of eight. */
    /**
     * Gold a made-up rival earns less each round than a player would. Rivals shop like the bot and play with a Commander, Coach and Sponsor
     * of their own, so equal pay makes each as good as the player and the player wins the table about one run in four; two less brings it
     * back to about the 58% the bot wins against made-up boards (measured with `gauntlet:simulate --picks`).
     */
    public const RIVAL_INCOME_PENALTY = 2;

    /**
     * How strong the table is, chosen when a run starts: the gold each rival earns less than a player would, and the share
     * of rivals (percent) that play for merges like the `stars` bot (the rest shop plainly). Runs saved before this keep the
     * old table (the penalty above, and the rivals' scale deciding who plays for merges).
     */
    public const DIFFICULTIES = [
        // measured (200 runs each, picks, the `stars` bot as the player): easy 72.5% of runs won, normal 39%, hard 28%
        'easy' => ['income_penalty' => 2, 'stars_pct' => 30],
        'normal' => ['income_penalty' => 0, 'stars_pct' => 60],
        // a negative penalty is a bonus: hard rivals earn a gold more than the player
        'hard' => ['income_penalty' => -1, 'stars_pct' => 100],
    ];

    public const DEFAULT_DIFFICULTY = 'normal';

    public const POOL_COPIES = [1 => 29, 2 => 22, 3 => 18, 4 => 12, 5 => 10];

    /**
     * The chance of each tier showing in a shop slot, in percent, by level.
     *
     * @var array<int, list<int>>
     */
    public const SHOP_ODDS = [
        2 => [100, 0, 0, 0, 0],
        3 => [75, 25, 0, 0, 0],
        4 => [55, 30, 15, 0, 0],
        5 => [45, 33, 20, 2, 0],
        6 => [30, 40, 25, 5, 0],
        7 => [19, 30, 35, 15, 1],
        8 => [18, 25, 36, 20, 1],
        9 => [10, 20, 25, 35, 10],
    ];

    /** From this round on, a Commander's buffs are this many percent of what the card says: the veterans of Holdfast. */
    public const COMMANDER_UPGRADES = [10 => 150, 20 => 200];

    /** How far a Commander has risen by this round: 0, 1 or 2. */
    public static function commanderRank(int $round): int
    {
        return count(array_filter(array_keys(self::COMMANDER_UPGRADES), fn (int $from) => $round >= $from));
    }

    /** The share of its buffs, in percent, a Commander gives in this round. */
    public static function commanderPercent(int $round): int
    {
        $percent = 100;
        foreach (self::COMMANDER_UPGRADES as $from => $pct) {
            $percent = $round >= $from ? $pct : $percent;
        }

        return $percent;
    }

    /** What a unit of this tier and stars sells for: everything it cost. */
    public static function sellValue(int $tier, int $star): int
    {
        return $tier * self::copies($star);
    }

    /** How many single copies a unit of this many stars is made of. */
    public static function copies(int $star): int
    {
        return 3 ** ($star - 1);
    }

    /** Gold from interest on savings: one for every ten held, up to a limit. */
    public static function interest(int $gold, int $limit = self::MAX_INTEREST): int
    {
        return min($limit, intdiv($gold, self::INTEREST_PER));
    }

    /** Bonus gold for a streak of wins or losses in a row: 2-3 in a row 1, 4-5 in a row 2, 6 or more 3. */
    public static function streakBonus(int $streak): int
    {
        return min(3, intdiv(abs($streak), 2));
    }

    /**
     * How strong a board is, for matching ghosts: the tier of every copy it is made of.
     *
     * @param  iterable<array{unit: string, star?: int}>  $units
     * @param  callable(string): int  $tierOf
     */
    public static function power(iterable $units, callable $tierOf): int
    {
        $power = 0;
        foreach ($units as $u) {
            $power += $tierOf($u['unit']) * self::copies($u['star'] ?? 1);
        }

        return $power;
    }

    /** The most a survivor-tier total adds to a loss: late boards are full of high tiers, and one loss should not take most of a run's health. */
    public const MAX_SURVIVOR_DAMAGE = 10;

    /** Health lost to a lost fight: a little more every few rounds, plus the tier of every unit the winner still has (a starred unit counts once), up to a cap. */
    public static function fightDamage(int $round, int $survivorTiers): int
    {
        return 2 + intdiv($round, 5) + min($survivorTiers, self::MAX_SURVIVOR_DAMAGE);
    }

    /** The share of a loss's damage (in percent) a rival takes: they fight about half their fights, so at full damage the table empties long before round 30. */
    public const RIVAL_DAMAGE_PCT = 55;

    /** What is left after a loss: a hit that would end a run that still has health leaves 1, so the run ends on a second loss, never on the first big one. */
    public static function healthAfter(int $hp, int $damage): int
    {
        return $hp > 1 && $hp - $damage <= 0 ? 1 : max(0, $hp - $damage);
    }
}
