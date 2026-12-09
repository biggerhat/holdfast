<?php

namespace App\Services\Gauntlet;

use App\Game\Gauntlet\Run\Rules;
use App\Game\Gauntlet\Run\RunEngine;
use App\Game\Gauntlet\UnitRegistry;

/** What the run page shows: the player's own state and the rules' numbers, ready to draw. A solo run has nothing to hide but the opponent's units. */
final class RunView
{
    public function __construct(private readonly UnitRegistry $registry) {}

    /** @return array<string, mixed> */
    public function for(RunEngine $run): array
    {
        return [
            'status' => $run->status,
            'round' => $run->round,
            'maxRounds' => Rules::MAX_ROUNDS,
            'hp' => $run->hp,
            'maxHp' => Rules::START_HP,
            'gold' => $run->gold,
            'level' => $run->level,
            'xp' => $run->xp,
            'xpToNext' => Rules::XP_TO_LEVEL[$run->level] ?? null,
            'streak' => $run->streak,
            'shop' => $run->shop,
            'bench' => $run->bench,
            'board' => (object) $run->board,
            'boardSize' => $run->level,
            'walls' => $run->walls,
            'wallsAllowed' => Rules::wallsAllowed($run->round),
            'opponent' => $run->opponent['label'] ?? null,
            'history' => array_map(fn (array $h) => ['round' => $h['round'], 'winner' => $h['winner'], 'damage' => $h['damage']], $run->history),
            'traits' => $this->traits($run),
            'rules' => [
                'rerollCost' => Rules::REROLL_COST,
                'xpCost' => Rules::XP_COST,
                'xpBought' => Rules::XP_BOUGHT,
                'interest' => Rules::interest($run->gold),
                'maxInterest' => Rules::MAX_INTEREST,
                'benchSize' => Rules::BENCH_SIZE,
            ],
        ];
    }

    /** @return array<string, array<string, mixed>> every unit, for names, costs, stats and abilities */
    public function catalogue(): array
    {
        $out = [];
        foreach ($this->registry->units() as $id => $u) {
            $out[$id] = ['id' => $id, 'name' => $u['name'], 'tier' => $u['tier'], 'theme' => $u['theme'], 'traits' => $u['traits'], 'stats' => $u['stats'], 'mana' => $u['mana'] ?? null, 'ability' => isset($u['ability']) ? ['name' => $u['ability']['name'], 'text' => $u['ability']['text']] : null];
        }

        return $out;
    }

    /** @return array<string, array{id: string, name: string, kind: string}> */
    public function traitNames(): array
    {
        return array_map(fn (array $t) => ['id' => $t['id'], 'name' => $t['name'], 'kind' => $t['kind'], 'tiers' => array_map(fn (array $tier) => ['count' => $tier['count'], 'buffs' => $tier['buffs']], $t['tiers'])], $this->registry->traits());
    }

    /**
     * Each trait on the board: how many distinct units carry it, the tier reached and the count that reaches the next.
     *
     * @return list<array{id: string, count: int, reached: int, next: ?int}>
     */
    private function traits(RunEngine $run): array
    {
        $units = [];
        foreach ($run->board as $held) {
            foreach ($this->registry->unit($held['unit'])['traits'] as $trait) {
                $units[$trait][$held['unit']] = true;
            }
        }
        $out = [];
        foreach ($units as $id => $ids) {
            $count = count($ids);
            $reached = 0;
            $next = null;
            foreach ($this->registry->trait($id)['tiers'] as $i => $tier) {
                if ($count >= $tier['count']) {
                    $reached = $i + 1;
                } elseif ($next === null) {
                    $next = $tier['count'];
                }
            }
            $out[] = ['id' => $id, 'count' => $count, 'reached' => $reached, 'next' => $next];
        }
        usort($out, fn (array $a, array $b) => [$b['reached'], $b['count'], $a['id']] <=> [$a['reached'], $a['count'], $b['id']]);

        return $out;
    }
}
