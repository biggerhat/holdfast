<?php

namespace App\Console\Commands;

use App\Game\Expedition\ExpeditionBot;
use App\Game\Expedition\ExpeditionEngine;
use App\Game\Gauntlet\UnitRegistry;
use App\Game\Skirmish\SkirmishRules;
use Illuminate\Console\Command;

/** For tuning Expeditions: how far the bot gets with each Champion. */
class ExpeditionSimulate extends Command
{
    protected $signature = 'holdfast:expedition {--runs=6} {--seed=1}';

    protected $description = 'Play Expeditions with the bot and report how far it gets';

    public function handle(UnitRegistry $units): int
    {
        foreach (SkirmishRules::default()->championIds() as $champion) {
            $floors = [];
            $won = 0;
            for ($i = 0; $i < (int) $this->option('runs'); $i++) {
                $e = new ExpeditionEngine((int) $this->option('seed') + $i, $champion, $units);
                $bot = new ExpeditionBot;
                for ($n = 0; $n < 3000 && ! $e->isFinished(); $n++) {
                    $bot->step($e);
                }
                $floors[] = $e->floor();
                $won += $e->won ? 1 : 0;
            }
            sort($floors);
            $this->line(sprintf('%-12s floor median %2d (min %2d, max %2d)  won %d/%d', $champion, $floors[intdiv(count($floors), 2)], $floors[0], end($floors), $won, count($floors)));
        }

        return self::SUCCESS;
    }
}
