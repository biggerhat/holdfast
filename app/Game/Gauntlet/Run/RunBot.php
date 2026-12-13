<?php

namespace App\Game\Gauntlet\Run;

use App\Game\Gauntlet\Battle\Arena;
use App\Game\Gauntlet\Battle\BattleResult;
use App\Game\Gauntlet\UnitRegistry;
use App\Game\Hex\Hex;

/**
 * A plain shop player: fills the board, buys what completes a merge or shares traits with what it has (preferring units
 * with better stats within a tier), spends spare gold on levels once the board is full, keeps a little gold for interest
 * from the middle of the run, forms its team up compactly (sturdy melee in front, long-ranged behind) and fights.
 * It is the opponent for balance runs and what plays on for someone whose clock ran out.
 */
final class RunBot
{
    /** What a unit of the theme the bot is building is worth in its buying score, about one copy already held. */
    private const FOCUS_BONUS = 6;

    /** Gold above the reserve and the price that a paid reroll needs. */
    private const REROLL_SPARE = 4;

    /** Changes the oracle makes to a board it rehearsed losing, and the score of a won fight. */
    private const MAX_CHANGES = 3;

    private const WON = 100000;

    private int $roundSeen = 0;

    private int $rerolls = 0;

    /** Moves the oracle decided on before the fight, still to be made. @var list<array<string, mixed>> */
    private array $queue = [];

    private bool $planned = false;

    private bool $arranged = false;

    /**
     * 'basic' shops sensibly. 'oracle' shops the same and then, knowing who it will fight, rehearses the fight and
     * rearranges its board until it wins: a ceiling for what perfect placement is worth, not a fair player.
     */
    public function __construct(private readonly UnitRegistry $registry, private readonly int $maxRerolls = 2, private readonly string $skill = 'basic') {}

    /** 'stars' shops like 'basic' but plays for merges: copies it already holds count three times as much, and it rerolls more while it holds a pair. */
    private function stars(): bool
    {
        return $this->skill === 'stars';
    }

    /** True when two copies of one unit are held, so the third is worth looking for. */
    private function holdsPair(RunEngine $run): bool
    {
        $seen = [];
        foreach ([...$run->bench, ...array_values($run->board)] as $held) {
            if ($held !== null && $held['star'] === 1 && ($seen[$held['unit']] = ($seen[$held['unit']] ?? 0) + 1) >= 2) {
                return true;
            }
        }

        return false;
    }

    /** 'economy' plays for interest and levels: it keeps a big reserve, buys experience before the board is full, and rerolls little. */
    private function economy(): bool
    {
        return $this->skill === 'economy';
    }

    private function oracle(): bool
    {
        return $this->skill === 'oracle';
    }

    /** 'smart' is a fair strong player: it tests swaps of its units against made-up opponents of the round, never the real one. */
    private function smart(): bool
    {
        return $this->skill === 'smart';
    }

    /** How many made-up opponents the smart bot tests against, and how many swaps it may make. */
    private const SMART_OPPONENTS = 2;

    private const SMART_CHANGES = 2;

    /** Gold kept back from the shop for interest. */
    private function reserve(RunEngine $run): int
    {
        if ($this->economy()) {
            return $run->round >= 3 ? 30 : 10;
        }

        return $run->round >= 5 ? 10 : 0;
    }

    /** How good a unit is on its own, beyond its tier: the square root of its health times its damage a second. */
    private function rating(string $unit): int
    {
        $s = $this->registry->unit($unit)['stats'];
        // armor makes health go further; crits make the attack hit harder on average
        $health = $s['hp'] * (100 + ($s['armor'] ?? 0)) / 100;
        $attack = $s['attack'] * (1 + ($s['crit_pct'] ?? 0) * (($s['crit_dmg_pct'] ?? 150) - 100) / 10000);

        return (int) sqrt($health * $attack * 10 / $s['attack_interval']);
    }

    /** @return array<string, mixed> the next action to take this round */
    public function nextAction(RunEngine $run): array
    {
        if ($run->round !== $this->roundSeen) {
            $this->roundSeen = $run->round;
            $this->rerolls = 0;
            $this->planned = false;
            $this->arranged = false;
            $this->queue = [];
        }
        if ($run->event !== null) {
            // the answer worth most (gold counts one each, experience a little less, health by how hurt it is, a unit by its tier)
            $best = [null, -1.0];
            foreach (Events::default()->event($run->event)['choices'] as $i => $choice) {
                if ($run->eventProblem($choice) !== null) {
                    continue;
                }
                $gamble = isset($choice['gamble']) ? ($choice['gamble']['pct'] * $choice['gamble']['win'] + (100 - $choice['gamble']['pct']) * $choice['gamble']['lose']) / 100 : 0;
                $hurt = 1 + (Rules::START_HP - $run->hp) / 10;
                $value = ($choice['gold'] ?? 0) + $gamble + 0.7 * ($choice['xp'] ?? 0) + $hurt * 0.5 * ($choice['hp'] ?? 0) + 4 * ($choice['unit_tier'] ?? 0) + 1.2 * ($choice['rerolls'] ?? 0);
                if ($value > $best[1]) {
                    $best = [$i, $value];
                }
            }

            return ['type' => 'event', 'index' => $best[0] ?? 0];
        }
        if ($run->offer !== null) {
            // the best of the relics on offer, by the score each carries in relics.json
            $scores = array_map(fn (string $id) => Relics::default()->relic($id)['score'] ?? 0, $run->offer);
            arsort($scores);

            return ['type' => 'relic', 'index' => array_key_first($scores)];
        }
        if ($this->queue !== []) {
            return array_shift($this->queue);
        }
        // 1. a unit waiting on the bench goes onto a free place on the board
        if (count($run->board) < $run->boardSize()) {
            foreach ($run->bench as $i => $held) {
                if ($held !== null) {
                    return ['type' => 'move', 'from' => ['zone' => 'bench', 'ref' => $i], 'to' => ['zone' => 'board', 'ref' => $this->tileFor($run, $held['unit'])]];
                }
            }
        }
        // 2. a stronger unit on the bench takes the place of the weakest on the board
        $weakest = $this->weakest($run->board);
        foreach ($run->bench as $i => $held) {
            if ($held !== null && $weakest !== null && $this->power($held) > $this->power($run->board[$weakest])) {
                return ['type' => 'move', 'from' => ['zone' => 'bench', 'ref' => $i], 'to' => ['zone' => 'board', 'ref' => $weakest]];
            }
        }
        // 3. buy the best unit on offer that is worth having
        $reserve = $this->reserve($run);
        $focus = $this->focus($run);
        $best = null;
        foreach ($run->shop as $slot => $unit) {
            if ($unit === null) {
                continue;
            }
            $def = $this->registry->unit($unit);
            $owned = $this->owned($run, $unit);
            $fits = count(array_filter($run->bench, fn ($b) => $b === null)) > 0 || $owned >= 2;
            // a single copy of something new is only worth it with a place for it, or if it beats the weakest unit fielded
            $room = $run->boardSize() - count($run->board) - count(array_filter($run->bench));
            $better = $weakest !== null && $this->power(['unit' => $unit, 'star' => 1]) > $this->power($run->board[$weakest]);
            $onPlan = $def['theme'] === $focus || $this->sharedTraits($run, $def) > 0;
            if (! $fits || ($owned === 0 && ! $onPlan && count($run->board) >= $run->boardSize()) || ($owned === 0 && $room <= 0 && ! $better) || $run->gold < $run->unitCost($def['id']) || ($run->gold - $run->unitCost($def['id']) < $reserve && $owned === 0 && count($run->board) >= $run->boardSize())) {
                continue;
            }
            $score = $owned * ($this->stars() ? 30 : 10) + $this->sharedTraits($run, $def) * 2 + ($def['theme'] === $focus ? self::FOCUS_BONUS : 0) + $def['tier'] * 2 + intdiv($this->rating($unit), 40) + (count($run->board) < $run->boardSize() ? 5 : 0);
            if ($best === null || $score > $best[0]) {
                $best = [$score, $slot];
            }
        }
        if ($best !== null && ($best[0] >= 6)) {
            return ['type' => 'buy', 'slot' => $best[1]];
        }
        // 4. gear: put what the stash holds on the strongest unit with the slot free, and buy an item with gold to spare
        foreach ($run->stash as $index => $id) {
            $carrier = $this->carrier($run, Items::default()->find($id)['slot']);
            if ($carrier !== null) {
                return ['type' => 'equip', 'item' => $index, 'to' => ['zone' => 'board', 'ref' => $carrier]];
            }
        }
        if (count($run->stash) < Rules::STASH_SIZE && $run->gold >= Rules::ITEM_COST + $reserve) {
            foreach ($run->armory as $slot => $id) {
                if ($id !== null && $this->carrier($run, Items::default()->find($id)['slot']) !== null) {
                    return ['type' => 'buy_item', 'slot' => $slot];
                }
            }
        }
        // 4. spare gold goes into levels, then into looking at more units
        if ($run->level < Rules::MAX_LEVEL && $run->gold >= $run->xpCost() + $reserve && (count($run->board) >= $run->boardSize() || $this->economy())) {
            return ['type' => 'buy_xp'];
        }
        // a reroll that costs nothing is always worth a look; a paid one only with gold to spare
        if ($run->rerollCost() === 0 || ($this->rerolls < $this->maxRerolls + ($this->stars() && $this->holdsPair($run) ? 4 : 0) && $run->gold >= $run->rerollCost() + $reserve + ($this->stars() && $this->holdsPair($run) ? 0 : self::REROLL_SPARE))) {
            $this->rerolls++;

            return ['type' => 'reroll'];
        }

        if (! $this->arranged) {
            $this->arranged = true;
            $this->queue = $this->arrange($run);
            if ($this->queue !== []) {
                return array_shift($this->queue);
            }
        }

        if (($this->oracle() || $this->smart()) && ! $this->planned) {
            // the shop is done: rehearse the fight, and if it would be lost try other places for the units
            $this->planned = true;
            $this->queue = $this->plan($run);
            if ($this->queue !== []) {
                return array_shift($this->queue);
            }
        }

        return ['type' => 'ready'];
    }

    /**
     * Fight the coming opponent in rehearsal. When that is lost, try every swap or move of a unit, keep
     * the single best change, and go on from there (up to three changes) until the fight is won.
     *
     * @return list<array<string, mixed>>
     */
    private function plan(RunEngine $run): array
    {
        if ($run->board === [] || $run->opponent === null) {
            return [];
        }
        $board = $run->board;
        $walls = $run->walls;
        // the oracle and the smart bot may try anything (a ceiling for placement, not a fair player)
        $smart = $this->smart() && ! $this->oracle();
        $tests = PHP_INT_MAX;
        // the smart bot cannot see its opponent: it tries made-up ones of the round (a boss is on show, so it is the real one)
        $against = $smart ? $this->samples($run) : [null];
        $score = fn (array $b, array $w): int => array_sum(array_map(fn ($opp) => $this->score($run->rehearse($b, $w, $opp)), $against));
        $best = $score($board, $walls);
        $tests--;
        $actions = [];
        $changes = $smart ? self::SMART_CHANGES : self::MAX_CHANGES;
        for ($change = 0; $change < $changes && $best < self::WON * count($against) && $tests > 0; $change++) {
            $pick = null;
            $candidates = [...$this->candidates($run, $board, $walls, swapsOnly: $smart)];
            if ($tests < count($candidates)) {
                $sample = [];
                for ($i = 0; $i < $tests; $i++) {
                    $sample[] = $candidates[Rand::draw($run->seed, $run->round * 1000 + $change * 100 + $i, count($candidates))];
                }
                $candidates = $sample;
            }
            foreach ($candidates as [$action, $nextBoard, $nextWalls]) {
                $tests--;
                $value = $score($nextBoard, $nextWalls);
                if ($value > $best) {
                    $best = $value;
                    $pick = [$action, $nextBoard, $nextWalls];
                }
            }
            if ($pick === null) {
                break;
            }
            [$action, $board, $walls] = $pick;
            $actions[] = $action;
        }

        return $actions;
    }

    /**
     * Swaps that put the sturdy melee units in front, the long-ranged and the supports behind, in a tight block.
     *
     * @return list<array<string, mixed>>
     */
    private function arrange(RunEngine $run): array
    {
        $board = $run->board;
        if (count($board) < 2) {
            return [];
        }
        $tiles = array_values(Arena::zone('a'));
        usort($tiles, fn (Hex $x, Hex $y) => [$x->r, abs($x->q + intdiv($x->r, 2)), $x->q] <=> [$y->r, abs($y->q + intdiv($y->r, 2)), $y->q]);
        $slots = array_map(fn (Hex $h) => $h->key(), array_slice($tiles, 0, count($board)));
        $keys = array_keys($board);
        $rank = function (string $hex) use ($board): array {
            $def = $this->registry->unit($board[$hex]['unit']);

            return [$this->backliner($board[$hex]['unit']), -$def['stats']['hp']];
        };
        usort($keys, fn (string $x, string $y) => $rank($x) <=> $rank($y));
        // $keys[i] is the unit (named by where it stands now) that belongs on $slots[i]
        $pos = array_combine($keys, $keys);
        $at = array_combine($keys, $keys);
        $actions = [];
        foreach ($slots as $i => $slot) {
            $unit = $keys[$i];
            $cur = $pos[$unit];
            if ($cur === $slot) {
                continue;
            }
            $actions[] = ['type' => 'move', 'from' => ['zone' => 'board', 'ref' => $cur], 'to' => ['zone' => 'board', 'ref' => $slot]];
            $other = $at[$slot] ?? null;
            $at[$slot] = $unit;
            $pos[$unit] = $slot;
            unset($at[$cur]);
            if ($other !== null) {
                $at[$cur] = $other;
                $pos[$other] = $cur;
            }
        }

        return $actions;
    }

    /** 0 for a unit that fights up front; more the further back it belongs. */
    private function backliner(string $unit): int
    {
        $def = $this->registry->unit($unit);
        $base = min($def['stats']['range'] + (in_array('support', $def['traits'], true) ? 1 : 0), 4) - 1 + (int) ($def['stats']['range'] > 1);

        // a unit whose attack looks after allies belongs behind the ones that fight
        return in_array($def['attack']['kind'] ?? 'normal', ['heal_ally', 'ward_ally', 'charge_ally'], true) ? max($base, 2) : $base;
    }

    /**
     * Made-up opponents for this round, as strong as a real one (`BotBoard`, other seeds). A boss is the one opponent known in advance.
     *
     * @return list<?array<string, mixed>>
     */
    private function samples(RunEngine $run): array
    {
        if (isset($run->opponent['boss'])) {
            return [null];
        }
        $out = [];
        for ($k = 1; $k <= self::SMART_OPPONENTS; $k++) {
            $out[] = BotBoard::build($run->seed + 7919 * $k + 17, $run->round, $this->registry);
        }

        return $out;
    }

    /** A fight won is worth more than any amount of health left in a lost one. */
    private function score(BattleResult $result): int
    {
        $health = array_sum(array_column($result->survivors, 'hp'));

        return match ($result->winner) {
            'a' => self::WON + $health,
            'b' => -$health,
            default => 0,
        };
    }

    /**
     * Every single change worth trying: any two units swapped, any unit moved to a free tile.
     *
     * @param  array<string, array{unit: string, star: int}>  $board
     * @param  list<string>  $walls
     * @return iterable<array{0: array<string, mixed>, 1: array<string, array{unit: string, star: int}>, 2: list<string>}>
     */
    private function candidates(RunEngine $run, array $board, array $walls, bool $swapsOnly = false): iterable
    {
        $zone = array_map(fn (Hex $h) => $h->key(), Arena::zone('a'));
        $tiles = array_keys($board);
        foreach ($tiles as $i => $from) {
            foreach (array_slice($tiles, $i + 1) as $to) {
                $next = $board;
                [$next[$from], $next[$to]] = [$board[$to], $board[$from]];
                yield [['type' => 'move', 'from' => ['zone' => 'board', 'ref' => $from], 'to' => ['zone' => 'board', 'ref' => $to]], $next, $walls];
            }
            foreach ($swapsOnly ? [] : $zone as $free) {
                if (! isset($board[$free])) {
                    $next = $board;
                    unset($next[$from]);
                    $next[$free] = $board[$from];
                    yield [['type' => 'move', 'from' => ['zone' => 'board', 'ref' => $from], 'to' => ['zone' => 'board', 'ref' => $free]], $next, $walls];
                }
            }
        }
    }

    /** The tile of the strongest unit on the board that has this slot free, or null. */
    private function carrier(RunEngine $run, string $slot): ?string
    {
        $best = null;
        foreach ($run->board as $tile => $held) {
            if (isset($held['items'][$slot])) {
                continue;
            }
            if ($best === null || $this->power($held) > $this->power($run->board[$best])) {
                $best = (string) $tile;
            }
        }

        return $best;
    }

    /** A reason to prefer one theme: what the Commander is, else the theme of most of the units held so far. */
    private function focus(RunEngine $run): ?string
    {
        if ($run->picks !== null) {
            return $run->picks['commander'];
        }
        $count = [];
        foreach ([...$run->bench, ...array_values($run->board)] as $held) {
            if ($held !== null) {
                $theme = $this->registry->unit($held['unit'])['theme'];
                $count[$theme] = ($count[$theme] ?? 0) + Rules::copies($held['star']);
            }
        }
        arsort($count);

        return array_key_first($count);
    }

    /** @param  array{unit: string, star: int}  $held */
    private function power(array $held): int
    {
        $def = $this->registry->unit($held['unit']);

        return (int) (($def['tier'] * 10 + intdiv($this->rating($held['unit']), 20)) * Rules::copies($held['star']));
    }

    /** @param  array<string, array{unit: string, star: int}>  $board */
    private function weakest(array $board): ?string
    {
        $weakest = null;
        foreach ($board as $hex => $held) {
            if ($weakest === null || $this->power($held) < $this->power($board[$weakest])) {
                $weakest = $hex;
            }
        }

        return $weakest;
    }

    private function owned(RunEngine $run, string $unit): int
    {
        $n = 0;
        foreach ([...$run->bench, ...array_values($run->board)] as $held) {
            $n += $held !== null && $held['unit'] === $unit && $held['star'] === 1 ? 1 : 0;
        }

        return $n;
    }

    /** @param  array<string, mixed>  $def */
    private function sharedTraits(RunEngine $run, array $def): int
    {
        $have = [];
        foreach ($run->board as $held) {
            foreach ($this->registry->unit($held['unit'])['traits'] as $t) {
                $have[$t] = true;
            }
        }

        return count(array_filter($def['traits'], fn (string $t) => isset($have[$t])));
    }

    /** Melee units take the front places, ranged units hold back. (Tried: the middle of the board first; it lost far more fights, see docs/AUTOBATTLER.md.) */
    private function tileFor(RunEngine $run, string $unit): string
    {
        $ranged = $this->registry->unit($unit)['stats']['range'] >= 2;
        $free = array_values(array_filter(Arena::zone('a'), fn ($h) => ! isset($run->board[$h->key()])));
        if ($ranged) {
            $back = array_values(array_filter($free, fn ($h) => $h->r >= 2));

            return ($back[0] ?? $free[0])->key();
        }

        return $free[0]->key();
    }
}
