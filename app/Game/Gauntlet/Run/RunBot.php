<?php

namespace App\Game\Gauntlet\Run;

use App\Game\Gauntlet\Battle\Arena;
use App\Game\Gauntlet\UnitRegistry;

/**
 * A plain shop player: fills the board, buys what completes a merge or shares traits with what it has, spends spare gold
 * on levels once the board is full, keeps a little gold for interest from the middle of the run, and fights.
 * It is the opponent for balance runs and what plays on for someone whose clock ran out.
 */
final class RunBot
{
    /** What a unit of the theme the bot is building is worth in its buying score, about one copy already held. */
    private const FOCUS_BONUS = 6;

    private int $roundSeen = 0;

    private int $rerolls = 0;

    public function __construct(private readonly UnitRegistry $registry, private readonly int $maxRerolls = 2) {}

    /** @return array<string, mixed> the next action to take this round */
    public function nextAction(RunEngine $run): array
    {
        if ($run->round !== $this->roundSeen) {
            $this->roundSeen = $run->round;
            $this->rerolls = 0;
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
        $reserve = $run->round >= 5 ? 10 : 0;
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
            $score = $owned * 10 + $this->sharedTraits($run, $def) * 2 + ($def['theme'] === $focus ? self::FOCUS_BONUS : 0) + $def['tier'] * 2 + (count($run->board) < $run->boardSize() ? 5 : 0);
            if ($best === null || $score > $best[0]) {
                $best = [$score, $slot];
            }
        }
        if ($best !== null && ($best[0] >= 6)) {
            return ['type' => 'buy', 'slot' => $best[1]];
        }
        // 4. spare gold goes into levels, then into looking at more units
        if ($run->level < Rules::MAX_LEVEL && $run->gold >= $run->xpCost() + $reserve && count($run->board) >= $run->boardSize()) {
            return ['type' => 'buy_xp'];
        }
        if ($this->rerolls < $this->maxRerolls && $run->gold >= $run->rerollCost() + $reserve + 4) {
            $this->rerolls++;

            return ['type' => 'reroll'];
        }

        return ['type' => 'ready'];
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
        return $this->registry->unit($held['unit'])['tier'] * Rules::copies($held['star']) * 10 + (int) ($this->registry->unit($held['unit'])['stats']['hp'] / 100);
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

    /** Melee units take the front places, ranged units hold back. */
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
