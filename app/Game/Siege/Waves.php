<?php

namespace App\Game\Siege;

use App\Game\Gauntlet\Run\Rand;
use App\Game\Gauntlet\UnitRegistry;

/**
 * Who comes in each wave, drawn from the run's seed so a wave is known before it is fought (the page shows it):
 * Gauntlet units of rising tiers down one to four lanes, and a beast (the Gauntlet's bosses) every fifth wave.
 */
final class Waves
{
    public function __construct(private readonly UnitRegistry $units, private readonly SiegeRules $rules) {}

    /**
     * @return array{lanes: list<int>, mutator: ?string, enemies: list<array<string, mixed>>}
     */
    public function wave(int $seed, int $n): array
    {
        $tierMax = min(5, 1 + intdiv($n - 1, 4));
        $laneCount = min(4, 1 + intdiv($n, 6));
        $lanes = [];
        for ($i = 0; count($lanes) < $laneCount; $i++) {
            $lane = Rand::draw($seed, $n * 1000 + 900 + $i, 6);
            if (! in_array($lane, $lanes, true)) {
                $lanes[] = $lane;
            }
        }
        $byTier = [];
        foreach ($this->units->units() as $u) {
            $byTier[(int) $u['tier']][] = $u;
        }
        // health grows by a share each wave, so it outruns a growing economy late on
        $hpPct = (int) round((int) $this->rules->d['hp_base_pct'] * (1 + (int) $this->rules->d['hp_growth_pct'] / 100) ** ($n - 1));
        $mutator = $this->mutator($seed, $n);
        $m = $mutator === null ? [] : $this->rules->d['mutators'][$mutator];
        $hpPct = intdiv($hpPct * (int) ($m['hp_pct'] ?? 100), 100);
        $enemies = [];
        $count = intdiv((5 + $n) * (int) ($m['count_pct'] ?? 100), 100);
        for ($i = 0; $i < $count; $i++) {
            $low = max(1, $tierMax - 2);
            $tier = $low + Rand::draw($seed, $n * 1000 + $i * 2, $tierMax - $low + 1);
            $pool = $byTier[$tier] ?? $byTier[1];
            $u = $pool[Rand::draw($seed, $n * 1000 + $i * 2 + 1, count($pool))];
            // from the middle of the run some of every few come as Siege-only support: medics who mend, bearers who rally
            $extras = ! ($this->rules->d['special_enemies'] ?? true) ? [] : array_values(array_filter($this->rules->d['extras'] ?? [], fn (array $x) => (int) $x['from_wave'] <= $n));
            $every = (int) ($this->rules->d['extra_every'] ?? 0);
            if ($extras !== [] && $every > 0 && $i % $every === $every - 1) {
                $id = array_keys(array_filter($this->rules->d['extras'], fn (array $x) => (int) $x['from_wave'] <= $n))[Rand::draw($seed, $n * 1000 + 700 + $i, count($extras))];
                $u = ['id' => $id, ...$this->rules->d['extras'][$id]];
                $tier = (int) $u['tier'];
            }
            $enemies[] = $this->enemy(count($enemies), $u, $tier, $hpPct, $lanes[$i % $laneCount], false, $n, $m);
        }
        if ($n % 5 === 0) {
            $beasts = array_values($this->units->beasts());
            $b = $beasts[Rand::draw($seed, $n * 1000 + 999, count($beasts))];
            $enemies[] = $this->enemy(count($enemies), $b, 5, intdiv($hpPct * (int) $this->rules->d['boss_hp_pct'], 100), $lanes[0], true, $n, []);
        }

        return ['lanes' => $lanes, 'mutator' => $mutator, 'enemies' => $enemies];
    }

    /** The wave's twist, if it has one: from `mutator_from`, about `mutator_chance`% of the waves, never a boss wave. */
    public function mutator(int $seed, int $n): ?string
    {
        $ids = array_keys($this->rules->d['mutators'] ?? []);
        if ($ids === [] || $n < (int) ($this->rules->d['mutator_from'] ?? 3) || $n % 5 === 0 || Rand::draw($seed, $n * 1000 + 950, 100) >= (int) ($this->rules->d['mutator_chance'] ?? 0)) {
            return null;
        }

        return $ids[Rand::draw($seed, $n * 1000 + 951, count($ids))];
    }

    /**
     * @param  array<string, mixed>  $u
     * @param  array<string, mixed>  $m  the wave's mutator
     * @return array<string, mixed>
     */
    private function enemy(int $id, array $u, int $tier, int $hpPct, int $lane, bool $boss, int $n, array $m): array
    {
        return [
            'id' => $id, 'unit' => $u['id'], 'name' => $u['name'], 'tier' => $tier,
            'hp' => max(1, intdiv((int) $u['stats']['hp'] * $hpPct, 100)),
            'armor' => (int) ($u['stats']['armor'] ?? 0) + (int) ($m['armor'] ?? 0),
            'move' => max(2, intdiv(intdiv(max(3, (int) ($u['stats']['move_interval'] ?? 8)) * (int) $this->rules->d['move_pct'], 100) * (int) ($m['move_pct'] ?? 100), 100)),
            'lane' => $lane, 'boss' => $boss, 'bounty' => $boss ? 15 : intdiv($tier * (int) ($m['bounty_pct'] ?? 100), 100),
            // how it meets barricades: fliers go over every structure, siege units break barricades down, the rest walk round
            'kind' => ! ($this->rules->d['special_enemies'] ?? true) ? 'walk' : (($u['kind'] ?? null) ?: (in_array('flight', $u['traits'] ?? [], true) ? 'fly' : (in_array('siege', $u['traits'] ?? [], true) ? 'break' : (in_array('skirmisher', $u['traits'] ?? [], true) && $n >= (int) ($this->rules->d['leap_from_wave'] ?? 99) ? 'leap' : 'walk')))),
            'perk' => $u['perk'] ?? null,
            // what it does to a wall or tower in its way, the Gauntlet unit's own attack scaled down to Siege's numbers
            'hit' => max(1, intdiv((int) ($u['stats']['attack'] ?? 40) * (int) ($this->rules->d['pathing']['hit_pct'] ?? 80), 100)),
            'shell' => (int) ($u['shell'] ?? 0),
            'hit_every' => max(4, (int) ($u['stats']['attack_interval'] ?? 10)),
        ];
    }
}
