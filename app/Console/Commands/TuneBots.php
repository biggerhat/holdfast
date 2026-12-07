<?php

namespace App\Console\Commands;

use App\Game\Sim\Bot;
use Illuminate\Console\Command;
use Symfony\Component\Process\Process;

class TuneBots extends Command
{
    protected $signature = 'holdfast:tune {--pairs=250 : Deals per candidate (each is played twice)} {--rounds=6 : Passes over every parameter} {--jobs=14 : Games run side by side} {--seed=1000} {--threshold=0.535 : Win rate a change needs to be kept} {--out=resources/game/bot_weights.json} {--only= : Comma list of parameters to tune}';

    protected $description = 'Hill-climb the bot weights: every parameter is nudged up and down and kept only if the nudged bot beats the current best';

    /** name => [step kind, up, down, min, max] : "mul" scales the value, "add" adds to it. */
    private const SPACE = [
        'tile_own' => ['mul', 1.4, 0.7, 0.2, 8], 'tile_enemy' => ['mul', 1.4, 0.7, 0.0, 8],
        'hp_own' => ['mul', 1.4, 0.7, 0.2, 6], 'hp_enemy' => ['mul', 1.4, 0.7, 0.2, 6],
        'energy_own' => ['mul', 1.6, 0.6, 0.0, 3], 'energy_enemy' => ['mul', 1.6, 0.6, 0.0, 3],
        'hand_own' => ['mul', 1.6, 0.6, 0.0, 3], 'hand_enemy' => ['mul', 1.6, 0.6, 0.0, 3],
        'equip_own' => ['mul', 1.5, 0.65, 0.0, 6], 'equip_enemy' => ['mul', 1.5, 0.65, 0.0, 6],
        'trap' => ['mul', 1.5, 0.65, 0.0, 6], 'ward' => ['mul', 1.6, 0.6, 0.0, 4], 'kill' => ['mul', 1.5, 0.65, 1, 40],
        'drone_own' => ['mul', 1.5, 0.65, 0.0, 6], 'drone_enemy' => ['mul', 1.5, 0.65, 0.0, 6],
        'debuff' => ['mul', 1.6, 0.6, 0.0, 4], 'renown' => ['mul', 1.5, 0.65, 0.0, 4], 'deferred' => ['mul', 1.5, 0.65, 0.0, 4],
        'charge' => ['mul', 1.6, 0.6, 0.0, 3], 'roots' => ['mul', 1.6, 0.6, 0.0, 4],
        'waste' => ['add', 0.25, -0.25, 0, 3], 'progress' => ['add', 1.0, -1.0, 0, 12], 'reach_out' => ['add', 0.8, -0.8, -4, 6], 'reach_in' => ['add', 0.8, -0.8, -4, 6],
        'low_hp' => ['add', 0.4, -0.4, -2, 3], 'core' => ['add', 1.5, -1.5, -6, 10], 'engage' => ['add', 4, -4, -10, 14],
        'bid_max' => ['add', 1, -1, 1, 8], 'bid_prob' => ['add', 0.15, -0.15, 0, 1], 'contest_prob' => ['add', 0.2, -0.2, 0, 1],
        'hold_energy' => ['add', 1, -1, 0, 6], 'noise' => ['mul', 2.0, 0.4, 0.0, 2],
    ];

    public function handle(): int
    {
        $out = str_starts_with((string) $this->option('out'), '/') ? (string) $this->option('out') : base_path((string) $this->option('out'));
        $best = Bot::DEFAULTS;
        if (is_file($out)) {
            $best = [...$best, ...array_map('floatval', json_decode((string) file_get_contents($out), true) ?: [])];
        }
        $names = $this->option('only') ? explode(',', (string) $this->option('only')) : array_keys(self::SPACE);
        $pairs = (int) $this->option('pairs');
        $threshold = (float) $this->option('threshold');

        for ($round = 1; $round <= (int) $this->option('rounds'); $round++) {
            $seed = (int) $this->option('seed') + $round * 100000;
            $jobs = [];
            foreach ($names as $name) {
                [$kind, $up, $down, $lo, $hi] = self::SPACE[$name];
                foreach ([$up, $down] as $step) {
                    $v = $kind === 'mul' ? $best[$name] * $step : $best[$name] + $step;
                    $v = max($lo, min($hi, $v));
                    if (abs($v - $best[$name]) < 1e-9) {
                        continue;
                    }
                    $jobs[] = ['name' => $name, 'value' => round($v, 3), 'weights' => [...$best, $name => round($v, 3)]];
                }
            }
            $this->info(sprintf('Round %d: %d candidates against the current best (%d games each).', $round, count($jobs), 2 * $pairs));
            $results = $this->evaluate($jobs, $best, $pairs, $seed);
            usort($results, fn ($a, $b) => $b['rate'] <=> $a['rate']);

            $better = array_values(array_filter($results, fn ($r) => $r['rate'] >= $threshold));
            foreach (array_slice($results, 0, 6) as $r) {
                $this->line(sprintf('  %-14s %7s  %.1f%%', $r['name'], $r['value'], 100 * $r['rate']));
            }
            if ($better === []) {
                $this->line('  nothing beat the current best.');

                continue;
            }
            // keep the best change per parameter, try them all together, and fall back to the single best if the mix is worse
            $chosen = [];
            foreach ($better as $r) {
                $chosen[$r['name']] ??= $r['value'];
            }
            $combined = [...$best, ...$chosen];
            $check = $this->evaluate([['name' => 'combined', 'value' => 0, 'weights' => $combined]], $best, $pairs * 2, $seed + 777)[0]['rate'];
            if ($check >= 0.52) {
                $best = $combined;
                $this->info(sprintf('  kept %d changes together (%.1f%% over the old best).', count($chosen), 100 * $check));
            } else {
                $top = $better[0];
                $best[$top['name']] = $top['value'];
                $this->info(sprintf('  the mix was only %.1f%%; kept %s = %s alone.', 100 * $check, $top['name'], $top['value']));
            }
            $this->save($out, $best);
        }
        $this->save($out, $best);
        $this->info('Tuned weights written to '.$out);

        return self::SUCCESS;
    }

    /** @param  list<array{name: string, value: float|int, weights: array<string, float>}>  $jobs @return list<array{name: string, value: float|int, rate: float}> */
    private function evaluate(array $jobs, array $best, int $pairs, int $seed): array
    {
        $done = [];
        $running = [];
        $queue = $jobs;
        $limit = max(1, (int) $this->option('jobs'));
        while ($queue !== [] || $running !== []) {
            while ($queue !== [] && count($running) < $limit) {
                $job = array_shift($queue);
                $p = new Process([PHP_BINARY, 'artisan', 'holdfast:duel', '--a='.json_encode($job['weights']), '--b='.json_encode($best), '--pairs='.$pairs, '--seed='.$seed], base_path());
                $p->setTimeout(3600);
                $p->start();
                $running[] = [$p, $job];
            }
            foreach ($running as $i => [$p, $job]) {
                if (! $p->isRunning()) {
                    $r = json_decode(trim($p->getOutput()), true);
                    $total = ($r['a'] ?? 0) + ($r['b'] ?? 0);
                    $done[] = ['name' => $job['name'], 'value' => $job['value'], 'rate' => $total > 0 ? $r['a'] / $total : 0.0];
                    unset($running[$i]);
                }
            }
            usleep(200000);
        }

        return $done;
    }

    /** @param  array<string, float>  $weights */
    private function save(string $path, array $weights): void
    {
        $changed = array_filter($weights, fn ($v, $k) => ! isset(Bot::DEFAULTS[$k]) || abs($v - Bot::DEFAULTS[$k]) > 1e-9, ARRAY_FILTER_USE_BOTH);
        ksort($changed);
        file_put_contents($path, json_encode((object) $changed, JSON_PRETTY_PRINT)."\n");
    }
}
