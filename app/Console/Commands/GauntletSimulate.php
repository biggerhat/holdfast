<?php

namespace App\Console\Commands;

use App\Game\Gauntlet\Run\Picks;
use App\Game\Gauntlet\Run\Rules;
use App\Game\Gauntlet\Run\RunBotDriver;
use App\Game\Gauntlet\Run\RunEngine;
use App\Game\Gauntlet\Run\UnitLedger;
use App\Game\Gauntlet\UnitRegistry;
use Illuminate\Console\Command;

class GauntletSimulate extends Command
{
    protected $signature = 'gauntlet:simulate
        {--runs=200 : Runs to play with the shop bot}
        {--seed=1 : The first run seed; run n uses seed + n}
        {--bot=basic : How well the shop bot plays: basic, stars (plays for merges), economy (plays for interest and levels), smart (tests swaps against made-up opponents: fair, slow) or oracle (rehearses the real fight and rearranges: a ceiling, slow)}
        {--only= : With --picks, give every run this pick, or these picks separated by commas (like commander:graviton or coach:saboteur,sponsor:helix-dynamics) and cycle the other two kinds, so picks are compared on the same seeds}
        {--solo : Play one opponent a round as before, with no table of eight}
        {--difficulty=normal : The table: easy, normal or hard (Rules::DIFFICULTIES)}
        {--table= : A table of your own instead, for tuning: {"income_penalty":1,"stars_pct":60}}
        {--picks : Give each run a Commander, Coach and Sponsor (cycling through them all) and report how each does}';

    protected $description = 'Play full auto-battler runs with the shop bot and report how far it gets and how each unit and trait does (JSON)';

    public function handle(): int
    {
        $registry = UnitRegistry::default();
        $runs = max(1, (int) $this->option('runs'));
        $first = (int) $this->option('seed');
        $ended = [];
        $placed = [];
        $won = 0;
        $levels = 0;
        $units = [];
        $traits = [];
        $byPick = [];
        $byRound = [];
        $ledger = [];
        $catalogue = $this->option('picks') ? Picks::default($registry) : null;

        for ($n = 0; $n < $runs; $n++) {
            $picks = $catalogue ? [
                'commander' => $catalogue->ids('commanders')[$n % 8],
                'coach' => $catalogue->ids('coaches')[intdiv($n, 8) % 6],
                'sponsor' => $catalogue->ids('sponsors')[(intdiv($n, 3) + $n) % 6],
            ] : null;
            if ($picks !== null && $this->option('only')) {
                // one or several (`coach:saboteur,sponsor:helix-dynamics`) picks held fixed
                foreach (explode(',', (string) $this->option('only')) as $one) {
                    [$kind, $id] = explode(':', $one);
                    $picks[$kind] = $id;
                }
            }
            $table = $this->option('table') ? json_decode((string) $this->option('table'), true, flags: JSON_THROW_ON_ERROR) : null;
            $run = RunEngine::start($first + $n, $registry, $picks, lobby: ! $this->option('solo'), difficulty: $table ?? (string) $this->option('difficulty'));
            $bot = new RunBotDriver($registry, (string) $this->option('bot'));
            for ($guard = 0; ! $run->isFinished() && $guard < Rules::MAX_ROUNDS + 5; $guard++) {
                $bot->act($run);
            }
            $ended[] = $run->round;
            if ($run->placement !== null) {
                $placed[] = $run->placement;
            }
            $won += $run->status === 'won' ? 1 : 0;
            $levels += $run->level;
            foreach ($picks ?? [] as $kind => $id) {
                $byPick["{$kind}:{$id}"]['runs'] = ($byPick["{$kind}:{$id}"]['runs'] ?? 0) + 1;
                $byPick["{$kind}:{$id}"]['rounds'] = ($byPick["{$kind}:{$id}"]['rounds'] ?? 0) + $run->round;
                $byPick["{$kind}:{$id}"]['won'] = ($byPick["{$kind}:{$id}"]['won'] ?? 0) + ($run->status === 'won' ? 1 : 0);
            }
            $ledger = UnitLedger::add($ledger, $run->stats);
            foreach ($run->history as $fight) {
                $win = $fight['winner'] === 'a' ? 1 : 0;
                $row = &$byRound[$fight['round']];
                $row['fights'] = ($row['fights'] ?? 0) + 1;
                $row['wins'] = ($row['wins'] ?? 0) + $win;
                $row['power'] = ($row['power'] ?? 0) + ($fight['power'] ?? 0);
                $row['enemy'] = ($row['enemy'] ?? 0) + ($fight['enemy_power'] ?? 0);
                $row['starred'] = ($row['starred'] ?? 0) + ($fight['starred'] ?? 0);
                unset($row);
                $seen = [];
                foreach ($fight['units'] as $unit) {
                    $units[$unit]['fights'] = ($units[$unit]['fights'] ?? 0) + 1;
                    $units[$unit]['wins'] = ($units[$unit]['wins'] ?? 0) + $win;
                    foreach ($registry->unit($unit)['traits'] as $trait) {
                        $seen[$trait] = true;
                    }
                }
                foreach (array_keys($seen) as $trait) {
                    $traits[$trait]['fights'] = ($traits[$trait]['fights'] ?? 0) + 1;
                    $traits[$trait]['wins'] = ($traits[$trait]['wins'] ?? 0) + $win;
                }
            }
        }

        sort($ended);
        $rate = fn (array $rows) => collect($rows)->map(fn (array $r) => ['fights' => $r['fights'], 'win_pct' => round(100 * $r['wins'] / $r['fights'], 1)])->sortKeys()->all();
        $this->line(json_encode([
            'runs' => $runs,
            'won' => $won,
            'average_placement' => $placed === [] ? null : round(array_sum($placed) / count($placed), 2),
            'first_place' => count(array_filter($placed, fn (int $p) => $p === 1)),
            'average_round_reached' => round(array_sum($ended) / $runs, 2),
            'median_round_reached' => $ended[intdiv(count($ended), 2)],
            'p10_round_reached' => $ended[intdiv(count($ended), 10)],
            'p90_round_reached' => $ended[min(count($ended) - 1, intdiv(count($ended) * 9, 10))],
            'average_level' => round($levels / $runs, 2),
            'picks' => collect($byPick)->map(fn (array $r) => ['runs' => $r['runs'], 'average_round' => round($r['rounds'] / $r['runs'], 1), 'won_pct' => round(100 * $r['won'] / $r['runs'], 1)])->sortKeys()->all(),
            'rounds' => collect($byRound)->sortKeys()->map(fn (array $r) => ['fights' => $r['fights'], 'win_pct' => round(100 * $r['wins'] / $r['fights'], 1), 'power' => round($r['power'] / $r['fights'], 1), 'enemy_power' => round($r['enemy'] / $r['fights'], 1), 'starred' => round($r['starred'] / $r['fights'], 2)])->all(),
            // per unit and star level, from the fights' logs: what one copy did in one fight (see UnitLedger)
            'unit_stats' => collect($ledger)->map(fn (array $s) => ['appearances' => $s['fights']] + collect(array_diff_key($s, ['fights' => 1]))->map(fn (int $v) => round($v / $s['fights'], 1))->all())->sortKeys()->all(),
            'units' => $rate($units),
            'traits' => $rate($traits),
        ], JSON_PRETTY_PRINT));

        return self::SUCCESS;
    }
}
