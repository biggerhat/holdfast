<?php

namespace App\Console\Commands;

use App\Game\Engine\RuleViolation;
use App\Game\Gauntlet\UnitRegistry;
use App\Game\Siege\SiegeBot;
use App\Game\Siege\SiegeEngine;
use App\Game\Siege\SiegeRules;
use Illuminate\Console\Command;

/**
 * For tuning The Lapse: whole tables of bots, one per seat, with plants who sabotage and defenders who vote with a given skill. The bots cannot
 * talk, so "skill" is a model: how often a defender names a real plant, and how often they name an innocent instead. Read the result as a curve
 * (how the plants do against tables that are better and worse at catching them), not as a measurement of people.
 */
class LapseSimulate extends Command
{
    protected $signature = 'holdfast:lapse {--games=20} {--seats=3,4,5,6,8 : table sizes} {--seed=1} {--detect=0 : the chance a defender names a real plant each wave} {--suspect=0.3 : the chance a defender who did not names an innocent} {--plants= : plants per table (default: the rules\') } {--quiet-plants : plants play straight: no jamming, no skimming} {--rules= : JSON of rules to change}';

    protected $description = 'Play The Lapse with bots at each table size and report who wins';

    public function handle(UnitRegistry $units): int
    {
        $rules = SiegeRules::default();
        if ($this->option('rules')) {
            $rules = $rules->with(json_decode((string) $this->option('rules'), true, flags: JSON_THROW_ON_ERROR));
        }
        $this->line(sprintf('detect %.2f, suspect %.2f (per vote), %s plants', (float) $this->option('detect'), (float) $this->option('suspect'), $this->option('quiet-plants') ? 'quiet' : 'sabotaging'));
        $this->line('seats  plants  defenders won  plants won  held (median)  plants caught  defenders lost');
        foreach (array_map('intval', explode(',', (string) $this->option('seats'))) as $seats) {
            $r = ['defenders' => 0, 'plants' => 0, 'held' => [], 'caught' => 0, 'plantsDealt' => 0, 'lost' => 0];
            for ($g = 0; $g < (int) $this->option('games'); $g++) {
                $this->play($units, $rules, $seats, (int) $this->option('seed') + $g, $r);
            }
            sort($r['held']);
            $games = (int) $this->option('games');
            $this->line(sprintf(
                '%-6d %-7s %12d%% %10d%% %14d %14.2f %15.2f',
                $seats,
                $r['plantsDealt'] / $games,
                round(100 * $r['defenders'] / $games),
                round(100 * $r['plants'] / $games),
                $r['held'][intdiv(count($r['held']), 2)],
                $r['caught'] / $games,
                $r['lost'] / $games,
            ));
        }

        return self::SUCCESS;
    }

    /** @param  array<string, mixed>  $r */
    private function play(UnitRegistry $units, SiegeRules $rules, int $seats, int $seed, array &$r): void
    {
        $champions = $rules->championIds();
        $e = new SiegeEngine($seed, $champions[0], $units, $rules);
        $e->coop = $e->lapse = $e->open = true;
        for ($i = 2; $i <= $seats; $i++) {
            $e->join($champions[($i - 1) % count($champions)]);
        }
        $e->act(1, ['type' => 'begin']);
        // the plants are drawn from the seed here, so the same table can be replayed
        mt_srand($seed);
        $order = range(1, $seats);
        shuffle($order);
        $count = $this->option('plants') !== null && $this->option('plants') !== '' ? (int) $this->option('plants') : (int) ($rules->d['lapse']['plants'][$seats] ?? 1);
        $e->roles = [];
        foreach ($order as $i => $seat) {
            $e->roles[$seat] = $i < $count ? 'plant' : 'defender';
        }
        ksort($e->roles);
        $r['plantsDealt'] += $count;
        $bots = [];
        foreach (range(1, $seats) as $seat) {
            $bots[$seat] = new SiegeBot('normal', $seat);
        }
        $caught = 0;
        $guard = 0;
        while (! $e->isFinished() && $guard++ < 80) {
            $active = $e->activeSeats();
            $plants = array_values(array_filter($active, fn (int $s) => $e->roles[$s] === 'plant'));
            $defenders = array_values(array_diff($active, $plants));
            $this->sabotage($e, $plants, $defenders);
            $this->vote($e, $plants, $defenders);
            // every seat still in, a ghost too, votes the first boon on offer
            while ($this->boonOpen($e) && ($voter = array_values(array_diff($e->boonVoters(), array_keys($e->boonVotes)))[0] ?? null) !== null) {
                $e->act($voter, ['type' => 'pick_boon', 'boon' => $e->offer[0] ?? '']);
            }
            foreach ($active as $seat) {
                if ($e->isFinished()) {
                    break;
                }
                if (! in_array($seat, $e->activeSeats(), true)) {
                    continue;   // voted out by the wave the last seat sent
                }
                $bots[$seat]->act($e);
            }
            $caught = count(array_filter($e->out, fn (string $role) => $role === 'plant'));
        }
        $side = $e->side();
        $r[$side === 'plants' ? 'plants' : 'defenders']++;
        $r['held'][] = $e->held();
        $r['caught'] += $caught;
        $r['lost'] += count(array_filter($e->out, fn (string $role) => $role === 'defender'));
    }

    /** Each plant jams the first tower that shoots, or else skims a defender, once a wave. @param list<int> $plants @param list<int> $defenders */
    private function sabotage(SiegeEngine $e, array $plants, array $defenders): void
    {
        if ($this->option('quiet-plants')) {
            return;
        }
        foreach ($plants as $plant) {
            $shooter = collect($e->structures)->filter(fn (array $s) => in_array($s['kind'], SiegeBot::SHOOTERS, true))->keys()->first();
            try {
                if ($shooter !== null) {
                    $e->act($plant, ['type' => 'jam', 'hex' => (string) $shooter]);
                } elseif ($defenders !== []) {
                    $e->act($plant, ['type' => 'skim', 'seat' => $defenders[array_rand($defenders)]]);
                }
            } catch (RuleViolation) {
            }
        }
    }

    private function boonOpen(SiegeEngine $e): bool
    {
        return $e->offer !== null && ! $e->isFinished();
    }

    /**
     * On a vote wave (every third) defenders name a real plant with the `detect` chance, an innocent with the `suspect` chance, and otherwise
     * abstain; plants all name the same defender. @param list<int> $plants @param list<int> $defenders
     */
    private function vote(SiegeEngine $e, array $plants, array $defenders): void
    {
        if (! $e->voteWave()) {
            return;
        }
        $framed = $defenders === [] ? null : $defenders[array_rand($defenders)];
        foreach ($plants as $plant) {
            $framed !== null ? $e->act($plant, ['type' => 'vote', 'seat' => $framed]) : $e->act($plant, ['type' => 'abstain']);
        }
        foreach ($defenders as $d) {
            $roll = mt_rand() / mt_getrandmax();
            if ($plants !== [] && $roll < (float) $this->option('detect')) {
                $e->act($d, ['type' => 'vote', 'seat' => $plants[0]]);   // a table that has spotted one names the same one
            } elseif ($roll < (float) $this->option('detect') + (float) $this->option('suspect') && array_diff($defenders, [$d]) !== []) {
                $others = array_values(array_diff($defenders, [$d]));
                $e->act($d, ['type' => 'vote', 'seat' => $others[array_rand($others)]]);
            } else {
                $e->act($d, ['type' => 'abstain']);
            }
        }
    }
}
