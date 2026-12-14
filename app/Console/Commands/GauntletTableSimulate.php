<?php

namespace App\Console\Commands;

use App\Game\Gauntlet\Run\Picks;
use App\Game\Gauntlet\Run\Rules;
use App\Game\Gauntlet\Table\TableEngine;
use App\Game\Gauntlet\UnitRegistry;
use Illuminate\Console\Command;

class GauntletTableSimulate extends Command
{
    protected $signature = 'gauntlet:table-simulate
        {--tables=100 : Tables to play}
        {--humans=4 : People at each table (1 to 8); the shop bot plays for every one of them}
        {--seed=1 : The first table seed; table n uses seed + n}
        {--difficulty=normal : How strong the made-up players are}';

    protected $description = 'Play whole Gauntlet tables with a shop bot in every person seat and report whether any seat, or being a person, is favoured (JSON)';

    public function handle(): int
    {
        $registry = UnitRegistry::default();
        $catalogue = Picks::default($registry);
        $tables = max(1, (int) $this->option('tables'));
        $humans = max(1, min(TableEngine::SIZE, (int) $this->option('humans')));
        $first = (int) $this->option('seed');
        $place = array_fill(1, TableEngine::SIZE, 0);
        $won = array_fill(1, TableEngine::SIZE, 0);
        $rounds = [];
        $people = ['placement' => 0, 'seats' => 0, 'won' => 0];
        $made = ['placement' => 0, 'seats' => 0, 'won' => 0];

        for ($n = 0; $n < $tables; $n++) {
            // each person's team is drawn from the table's seed, so no seat is tied to one Commander
            mt_srand($first + $n);
            $seats = [];
            for ($i = 0; $i < $humans; $i++) {
                $seats[] = ['name' => 'P'.($i + 1), 'picks' => [
                    'commander' => $catalogue->ids('commanders')[mt_rand(0, 7)], 'coach' => $catalogue->ids('coaches')[mt_rand(0, 5)], 'sponsor' => $catalogue->ids('sponsors')[mt_rand(0, 5)],
                ]];
            }
            $t = TableEngine::start($first + $n, $seats, (string) $this->option('difficulty'), 0, $registry);
            for ($guard = 0; ! $t->isFinished() && $guard < Rules::MAX_ROUNDS * 3 + 10; $guard++) {
                $t->forceAdvance();
            }
            $rounds[] = $t->round;
            foreach ($t->entrants as $e) {
                $place[$e['id']] += $e['placement'] ?? TableEngine::SIZE;
                $won[$e['id']] += ($e['placement'] ?? 0) === 1 ? 1 : 0;
                $group = $e['kind'] === 'human' ? 'people' : 'made';
                ${$group}['placement'] += $e['placement'] ?? TableEngine::SIZE;
                ${$group}['seats']++;
                ${$group}['won'] += ($e['placement'] ?? 0) === 1 ? 1 : 0;
            }
        }
        sort($rounds);
        $fair = round(100 / TableEngine::SIZE, 1);
        $this->line(json_encode([
            'tables' => $tables, 'humans' => $humans, 'difficulty' => $this->option('difficulty'),
            'rounds' => ['median' => $rounds[intdiv(count($rounds), 2)], 'p90' => $rounds[(int) floor(count($rounds) * 0.9)], 'max' => max($rounds)],
            'fair_win_pct' => $fair,
            'people' => ['mean_place' => round($people['placement'] / max(1, $people['seats']), 2), 'win_pct' => round(100 * $people['won'] / max(1, $people['seats']), 1)],
            'made_up' => ['mean_place' => round($made['placement'] / max(1, $made['seats']), 2), 'win_pct' => round(100 * $made['won'] / max(1, $made['seats']), 1)],
            'by_seat' => array_map(fn (int $id) => ['mean_place' => round($place[$id] / $tables, 2), 'win_pct' => round(100 * $won[$id] / $tables, 1), 'person' => $id <= $humans], array_combine(range(1, TableEngine::SIZE), range(1, TableEngine::SIZE))),
        ], JSON_PRETTY_PRINT));

        return self::SUCCESS;
    }
}
