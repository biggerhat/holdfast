<?php

namespace App\Console\Commands;

use App\Game\Delve\Delve;
use App\Game\Delve\DelveBot;
use App\Game\Delve\DelveRules;
use Illuminate\Console\Command;

class DelveSimulate extends Command
{
    protected $signature = 'delve:simulate {--runs=20} {--party=2 : players a run} {--champions= : comma list; random from all when empty} {--max-minutes=30 : game minutes before a run is stopped} {--seed=1}';

    protected $description = 'Bot parties run the dungeon with no network: how deep they get, how long a floor takes, what a tick costs.';

    public function handle(): int
    {
        $rules = DelveRules::default();
        $runs = max(1, (int) $this->option('runs'));
        $party = max(1, min(3, (int) $this->option('party')));
        $fixed = array_filter(explode(',', (string) $this->option('champions')));
        $limit = (int) $this->option('max-minutes') * 600;
        mt_srand((int) $this->option('seed'));
        $depths = [];
        $minutes = [];
        $capped = 0;
        $ms = [];
        $byChampion = [];
        for ($r = 0; $r < $runs; $r++) {
            $picks = [];
            for ($i = 0; $i < $party; $i++) {
                $picks[] = $fixed !== [] ? $fixed[$i % count($fixed)] : $rules->championIds()[mt_rand(0, 7)];
            }
            $d = new Delve($r + 1, $rules);
            foreach ($picks as $i => $c) {
                $d->join("b{$r}-{$i}", ucfirst($c), ['champion' => $c]);
            }
            $bot = new DelveBot($d, $rules);
            while (! $d->over && $d->tick < $limit) {
                $t = hrtime(true);
                foreach (array_keys($d->snapshot()['players']) as $seat) {
                    $bot->act($seat);
                }
                $d->step();
                $ms[] = (hrtime(true) - $t) / 1e6;
            }
            $depth = $d->over ? $d->floorNumber : $d->floorNumber;
            $capped += $d->over ? 0 : 1;
            $depths[] = $depth;
            $minutes[] = $d->tick / 600;
            foreach ($picks as $c) {
                $byChampion[$c][] = $depth;
            }
        }
        sort($depths);
        sort($minutes);
        sort($ms);
        $n = count($depths);
        $this->table(['runs', 'party', 'median floor', 'p90 floor', 'best', 'still alive at cap', 'median minutes', 'bot+sim ms/tick avg', 'p99'], [[
            $runs, $party, $depths[intdiv($n, 2)], $depths[(int) floor(($n - 1) * 0.9)], max($depths), $capped, round($minutes[intdiv($n, 2)], 1),
            round(array_sum($ms) / count($ms), 3), round($ms[(int) floor((count($ms) - 1) * 0.99)], 3),
        ]]);
        ksort($byChampion);
        $rows = [];
        foreach ($byChampion as $c => $ds) {
            $rows[] = [$c, count($ds), round(array_sum($ds) / count($ds), 1)];
        }
        $this->table(['champion', 'seats', 'avg floor reached'], $rows);

        return self::SUCCESS;
    }
}
