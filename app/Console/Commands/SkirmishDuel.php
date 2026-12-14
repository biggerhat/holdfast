<?php

namespace App\Console\Commands;

use App\Game\Skirmish\SkirmishBot;
use App\Game\Skirmish\SkirmishEngine;
use App\Game\Skirmish\SkirmishRules;
use Illuminate\Console\Command;

/** For tuning Skirmish: bot against bot over random teams, each Champion's win rate, the first seat's, and game length. */
class SkirmishDuel extends Command
{
    protected $signature = 'holdfast:skirmish {--games=200} {--seed=1}';

    protected $description = 'Play Skirmish bot against bot and report win rates';

    public function handle(): int
    {
        $rules = SkirmishRules::default();
        $ids = $rules->championIds();
        mt_srand((int) $this->option('seed'));
        $won = $played = [];
        $first = $draws = 0;
        $rounds = [];
        for ($g = 0; $g < (int) $this->option('games'); $g++) {
            $teams = [];
            foreach ([1, 2] as $seat) {
                $pool = $ids;
                shuffle($pool);
                $teams[$seat] = array_slice($pool, 0, $rules->teamSize());
            }
            $e = SkirmishEngine::start($teams, $rules);
            $bot = new SkirmishBot;
            for ($i = 0; $i < 200 && ! $e->isFinished(); $i++) {
                if (! $bot->act($e)) {
                    $e->forceAdvance();
                }
            }
            $rounds[] = $e->round;
            $onTime = ($onTime ?? 0) + ($e->round > (int) $rules->d['round_limit'] ? 1 : 0);
            $w = $e->winnerSeat();
            $draws += $w === null ? 1 : 0;
            $first += $w === 1 ? 1 : 0;
            foreach ([1, 2] as $seat) {
                foreach ($teams[$seat] as $id) {
                    $played[$id] = ($played[$id] ?? 0) + 1;
                    $won[$id] = ($won[$id] ?? 0) + ($w === $seat ? 1 : 0);
                }
            }
        }
        sort($rounds);
        $n = (int) $this->option('games');
        $this->line(sprintf('first seat won %.1f%%, draws %.1f%%, median %d rounds, %.0f%% reached the round limit', 100 * $first / $n, 100 * $draws / $n, $rounds[intdiv($n, 2)], 100 * ($onTime ?? 0) / $n));
        arsort($played);
        foreach (array_keys($played) as $id) {
            $this->line(sprintf('  %-12s %5.1f%% of %d', $id, 100 * ($won[$id] ?? 0) / $played[$id], $played[$id]));
        }

        return self::SUCCESS;
    }
}
