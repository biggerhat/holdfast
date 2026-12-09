<?php

namespace App\Console\Commands;

use App\Game\Gauntlet\Run\Rules;
use App\Game\Gauntlet\Run\RunBotDriver;
use App\Game\Gauntlet\Run\RunEngine;
use App\Game\Gauntlet\UnitRegistry;
use Illuminate\Console\Command;

class GauntletSimulate extends Command
{
    protected $signature = 'gauntlet:simulate
        {--runs=200 : Runs to play with the shop bot}
        {--seed=1 : The first run seed; run n uses seed + n}';

    protected $description = 'Play full auto-battler runs with the shop bot and report how far it gets and how each unit and trait does (JSON)';

    public function handle(): int
    {
        $registry = UnitRegistry::default();
        $runs = max(1, (int) $this->option('runs'));
        $first = (int) $this->option('seed');
        $ended = [];
        $won = 0;
        $levels = 0;
        $units = [];
        $traits = [];

        for ($n = 0; $n < $runs; $n++) {
            $run = RunEngine::start($first + $n, $registry);
            $bot = new RunBotDriver($registry);
            for ($guard = 0; ! $run->isFinished() && $guard < Rules::MAX_ROUNDS + 5; $guard++) {
                $bot->act($run);
            }
            $ended[] = $run->round;
            $won += $run->status === 'won' ? 1 : 0;
            $levels += $run->level;
            foreach ($run->history as $fight) {
                $win = $fight['winner'] === 'a' ? 1 : 0;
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
            'median_round_reached' => $ended[intdiv(count($ended), 2)],
            'p10_round_reached' => $ended[intdiv(count($ended), 10)],
            'p90_round_reached' => $ended[min(count($ended) - 1, intdiv(count($ended) * 9, 10))],
            'average_level' => round($levels / $runs, 2),
            'units' => $rate($units),
            'traits' => $rate($traits),
        ], JSON_PRETTY_PRINT));

        return self::SUCCESS;
    }
}
