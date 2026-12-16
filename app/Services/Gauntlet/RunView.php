<?php

namespace App\Services\Gauntlet;

use App\Game\Gauntlet\Run\Events;
use App\Game\Gauntlet\Run\Items;
use App\Game\Gauntlet\Run\Lobby;
use App\Game\Gauntlet\Run\Modifiers;
use App\Game\Gauntlet\Run\Picks;
use App\Game\Gauntlet\Run\Relics;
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
            'costs' => array_map(fn (?string $u) => $u === null ? null : $run->unitCost($u), $run->shop),
            'bench' => $run->bench,
            'board' => (object) $run->board,
            'boardSize' => $run->boardSize(),
            'boardRoom' => $run->boardRoom(),
            'walls' => $run->walls,
            'opponent' => $run->opponent['label'] ?? null,
            'boss' => $this->bossView($run->opponent['boss'] ?? null),
            // 'fighting' from the moment a fight is played until the screen has shown it and collected it
            'phase' => $run->pending !== null ? 'fighting' : 'shop',
            'lobby' => $run->rivals !== [],
            'standings' => $run->rivals === [] ? [] : $run->standings(),
            'recent' => $run->recent,
            'placement' => $run->placement,
            'difficulty' => $run->difficulty,
            'daily' => $run->daily,
            // each rival's board as it fought last round, to scout (never this round's: that is the scouting Coach's)
            'scout' => (object) $this->scout($run),
            'playersLeft' => $run->rivals === [] ? null : count($run->standing()) + ($run->status === 'lost' ? 0 : 1),
            'bossEvery' => Rules::BOSS_EVERY,
            'relics' => array_map(fn (string $id) => $this->relicView($id), $run->relics),
            'offer' => $run->offer === null ? null : array_map(fn (string $id) => $this->relicView($id), $run->offer),
            'offerAugment' => $run->offer !== null && (Relics::default()->relic($run->offer[0])['augment'] ?? false),
            'skipGold' => Rules::RELIC_SKIP_GOLD,
            'stash' => $run->stash,
            'loot' => $run->loot,
            'itemInfo' => collect(Items::default()->all())->mapWithKeys(fn (array $i) => [$i['id'] => ['id' => $i['id'], 'name' => $i['name'], 'slot' => $i['slot'], 'text' => $i['text']]])->all(),
            'itemRules' => ['bossDrops' => Rules::BOSS_DROPS, 'knockoutDrops' => Rules::KNOCKOUT_DROPS, 'sell' => Rules::ITEM_SELL, 'stash' => Rules::STASH_SIZE],
            'modifier' => $run->modifier === null ? null : $this->modifier(Modifiers::default()->find($run->modifier)),
            'shopLocked' => $run->shopLocked,
            'event' => $run->event === null ? null : $this->eventView($run),
            // a Coach that scouts shows what the opponent fields
            'matchup' => $this->matchup($run),
            'scouted' => $run->effect('scout') > 0 ? $this->scouted($run) : null,
            'picks' => $run->picks,
            'commanderPercent' => Rules::commanderPercent($run->round),
            'commanderRank' => Rules::commanderRank($run->round),
            'unitStats' => ['run' => (object) $run->stats, 'last' => (object) $run->lastStats],
            'history' => array_map(fn (array $h) => ['round' => $h['round'], 'winner' => $h['winner'], 'damage' => $h['damage']], $run->history),
            'traits' => $this->traits($run),
            'rules' => [
                'rerollCost' => $run->rerollCost(),
                'freeRerolls' => $run->freeRerolls,
                'xpCost' => $run->xpCost(),
                'xpBought' => Rules::XP_BOUGHT,
                // the chance of each tier in a shop slot, at this level and the next
                'odds' => Rules::SHOP_ODDS[$run->level],
                'nextOdds' => Rules::SHOP_ODDS[$run->level + 1] ?? null,
                'interest' => Rules::interest($run->gold, $run->maxInterest()),
                'maxInterest' => $run->maxInterest(),
                'income' => Rules::BASE_INCOME + $run->effect('income'),
                'winBonus' => 1 + $run->effect('win_bonus'),
                'benchSize' => count($run->bench),
            ],
        ];
    }

    /** @return array{commanders: list<array<string, mixed>>, coaches: list<array<string, mixed>>, sponsors: list<array<string, mixed>>} what the picker offers, without the effect numbers */
    public function picks(Picks $picks): array
    {
        $out = [];
        foreach (['commanders', 'coaches', 'sponsors'] as $kind) {
            $out[$kind] = array_map(fn (array $p) => ['id' => $p['id'], 'name' => $p['name'], 'text' => $p['text']], $picks->all($kind));
        }

        return $out;
    }

    /**
     * A rough read of the opponent against the board you have placed: units and tiers only (no buffs, no placement), so it is a hint and
     * not a forecast. The Coach who scouts still sees the actual units.
     */
    private function matchup(RunEngine $run): ?string
    {
        $theirs = $run->opponentPower();
        if ($theirs === null || $run->status !== 'shop') {
            return null;
        }
        $ours = $run->power();
        $ratio = $ours > 0 ? $theirs / $ours : INF;

        return match (true) {
            $ratio >= 1.5 => 'much stronger',
            $ratio >= 1.15 => 'stronger',
            $ratio >= 0.87 => 'about even',
            $ratio >= 0.65 => 'weaker',
            default => 'much weaker',
        };
    }

    /** @return array{id: string, name: string, text: string} */
    /** @return array{id: string, name: string, text: string, choices: list<array{label: string, text: string, problem: ?string}>} */
    private function eventView(RunEngine $run): array
    {
        $e = Events::default()->event((string) $run->event);

        return ['id' => $e['id'], 'name' => $e['name'], 'text' => $e['text'], 'flavor' => $e['flavor'] ?? null,
            'choices' => array_map(fn (array $c) => ['label' => $c['label'], 'text' => $c['text'], 'problem' => $run->eventProblem($c)], $e['choices'])];
    }

    /**
     * This round's boss, with its flavour line read from bosses.json (so runs saved before the line existed show it too).
     *
     * @return array<string, mixed>|null
     */
    public function bossView(mixed $boss): ?array
    {
        if (! is_array($boss) || ! is_string($boss['id'] ?? null)) {
            return null;
        }

        return [...$boss, 'flavor' => Relics::default()->boss($boss['id'])['flavor'] ?? null];
    }

    private function relicView(string $id): array
    {
        $r = Relics::default()->relic($id);

        return ['id' => $r['id'], 'name' => $r['name'], 'text' => $r['text'], 'augment' => $r['augment'] ?? false, 'flavor' => $r['flavor'] ?? null];
    }

    /** @return array<string, array<string, mixed>> every unit, and the bosses' beasts (marked `beast`), for names, costs, stats and abilities */
    public function catalogue(): array
    {
        $out = [];
        foreach ([...$this->registry->units(), ...$this->registry->beasts()] as $id => $u) {
            $out[$id] = [
                'id' => $id,
                'beast' => isset($this->registry->beasts()[$id]),
                'name' => $u['name'],
                'tier' => $u['tier'],
                'theme' => $u['theme'],
                'traits' => $u['traits'],
                'stats' => $u['stats'],
                'role' => $u['role'] ?? null,
                'attack' => isset($u['attack']) && $u['attack']['kind'] !== 'normal' ? ['kind' => $u['attack']['kind'], 'text' => $u['attack']['text']] : null,
                'passive' => isset($u['passive']) ? ['name' => $u['passive']['name'], 'text' => $u['passive']['text']] : null,
                'star_perks' => array_map(fn (array $p) => $p['rules'] ?? [], $u['star_perks'] ?? []),
                'energy' => $u['energy'] ?? null,
                'ability' => isset($u['ability']) ? ['name' => $u['ability']['name'], 'text' => $u['ability']['text']] : null,
                'flavor' => $u['flavor'] ?? null,
            ];
        }

        return $out;
    }

    /** @return array<string, array{id: string, name: string, kind: string}> */
    public function traitNames(): array
    {
        $tier = fn (array $t) => ['count' => $t['count'], 'buffs' => $t['buffs'], 'rules' => $t['rules'] ?? []];

        return array_map(fn (array $t) => [
            'id' => $t['id'],
            'name' => $t['name'],
            'kind' => $t['kind'],
            'tiers' => array_map($tier, $t['tiers']),
        ], $this->registry->traits());
    }

    /**
     * Each trait on the board: how many distinct units carry it, the tier reached and the count that reaches the next.
     *
     * `bench` is how many more the bench would add if it were fielded (units the board does not already count).
     *
     * @return list<array{id: string, count: int, reached: int, next: ?int, bench: int}>
     */
    /** @return array<int, array{round: int, units: list<array<string, mixed>>, walls: list<string>, traits: list<array{id: string, count: int, reached: int}>}> */
    private function scout(RunEngine $run): array
    {
        $out = [];
        foreach ($run->rivals as $r) {
            $seen = $r['seen'] ?? null;
            if ($seen === null) {
                continue;
            }
            // shown on the far (enemy) side of the board, as it would stand against you
            $flipped = Lobby::flip(['units' => $seen['units'], 'walls' => $seen['walls'] ?? []]);
            $out[$r['id']] = ['round' => $seen['round'], 'units' => $flipped['units'], 'walls' => $flipped['walls'], 'traits' => $this->activeTraits($seen['units'])];
        }

        return $out;
    }

    /**
     * The traits a board has switched on, counted as the fight counts them (one per unit, by `UnitRegistry::countKey`).
     *
     * @param  list<array{unit: string, star: int, hex: string}>  $units
     * @return list<array{id: string, count: int, reached: int}>
     */
    private function activeTraits(array $units): array
    {
        $counted = [];
        foreach ($units as $u) {
            foreach ($this->registry->traitsFor($u['unit'], $u['star']) as $trait) {
                $counted[$trait][UnitRegistry::countKey($trait, $u['hex'], $u['unit'])] = true;
            }
        }
        $out = [];
        foreach ($counted as $id => $keys) {
            $reached = count(array_filter($this->registry->trait($id)['tiers'], fn (array $t) => count($keys) >= $t['count']));
            if ($reached > 0) {
                $out[] = ['id' => $id, 'count' => count($keys), 'reached' => $reached];
            }
        }
        usort($out, fn (array $a, array $b) => [$b['reached'], $b['count'], $a['id']] <=> [$a['reached'], $a['count'], $b['id']]);

        return $out;
    }

    private function traits(RunEngine $run): array
    {
        $units = [];
        foreach ($run->board as $hex => $held) {
            foreach ($this->registry->traitsFor($held['unit'], $held['star']) as $trait) {
                $units[$trait][UnitRegistry::countKey($trait, $hex, $held['unit'])] = true;
            }
        }
        $bench = [];
        foreach ($run->bench as $slot => $held) {
            if ($held === null) {
                continue;
            }
            foreach ($this->registry->traitsFor($held['unit'], $held['star']) as $trait) {
                $key = UnitRegistry::countKey($trait, "bench-{$slot}", $held['unit']);
                if (! isset($units[$trait][$key])) {
                    $bench[$trait][$key] = true;
                }
            }
        }
        $extra = [];
        foreach ($run->bonusFor() as $key => $amount) {
            if (str_starts_with($key, UnitRegistry::COUNTS)) {
                $extra[substr($key, strlen(UnitRegistry::COUNTS))] = $amount;
            }
        }
        $out = [];
        foreach (array_keys($units + $bench) as $id) {
            $count = count($units[$id] ?? []) + ($extra[$id] ?? 0);
            $reached = 0;
            $next = null;
            foreach ($this->registry->trait($id)['tiers'] as $i => $tier) {
                if ($count >= $tier['count']) {
                    $reached = $i + 1;
                } elseif ($next === null) {
                    $next = $tier['count'];
                }
            }
            $out[] = ['id' => $id, 'count' => $count, 'reached' => $reached, 'next' => $next, 'bench' => count($bench[$id] ?? [])];
        }
        usort($out, fn (array $a, array $b) => [$b['reached'], $b['count'], $a['id']] <=> [$a['reached'], $a['count'], $b['id']]);

        return $out;
    }

    /**
     * @param  array<string, mixed>  $m
     * @return array<string, mixed>
     */
    private function modifier(array $m): array
    {
        return ['id' => $m['id'], 'name' => $m['name'], 'text' => $m['text'], 'flavor' => $m['flavor'] ?? null];
    }

    /**
     * The units the opponent was seen with (the Ghost Operator's scout).
     *
     * @return list<array<string, mixed>>
     */
    private function scouted(RunEngine $run): array
    {
        return array_map(fn (array $u) => [
            'unit' => $u['unit'],
            'star' => $u['star'],
            'role' => $this->registry->unit($u['unit'])['role'] ?? null,
        ], $run->opponent['units'] ?? []);
    }
}
