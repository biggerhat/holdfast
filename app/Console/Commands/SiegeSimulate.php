<?php

namespace App\Console\Commands;

use App\Game\Gauntlet\UnitRegistry;
use App\Game\Siege\SiegeBot;
use App\Game\Siege\SiegeEngine;
use App\Game\Siege\SiegeRules;
use Illuminate\Console\Command;

/** For tuning Siege: how far the plain bot gets with each Champion, over a number of seeds. */
class SiegeSimulate extends Command
{
    protected $signature = 'holdfast:siege {--runs=20} {--level=normal : normal, maze (walls the Reactor Core in with one hole) or none (the Champion alone)} {--seed=1} {--only= : just this Champion} {--layouts : compare the standard layouts (no walls, spread, funnel, thick funnel, full enclosure) instead of one level} {--rules= : JSON of rules to change, for tuning (e.g. {"break_ticks":10})} {--endless : no last wave: how many it holds} {--plain : no fliers, siege units, medics or bearers (how it was before them)}';

    protected $description = 'Play Siege with the bot and report how far it gets';

    public function handle(UnitRegistry $units): int
    {
        $rules = SiegeRules::default();
        if ($this->option('rules')) {
            $rules = $rules->with(json_decode((string) $this->option('rules'), true, flags: JSON_THROW_ON_ERROR));
        }
        if ($this->option('plain')) {
            $rules = $rules->with(['special_enemies' => false]);
        }
        if ($this->option('layouts')) {
            return $this->layouts($units, $rules);
        }
        foreach ($rules->championIds() as $champion) {
            if ($this->option('only') && $this->option('only') !== $champion) {
                continue;
            }
            $waves = [];
            $won = 0;
            for ($i = 0; $i < (int) $this->option('runs'); $i++) {
                $e = new SiegeEngine((int) $this->option('seed') + $i, $champion, $units, $rules, (bool) $this->option('endless'));
                $bot = new SiegeBot((string) $this->option('level'));
                while (! $e->isFinished()) {
                    $bot->act($e);
                }
                $waves[] = $e->lives > 0 ? $e->wave : $e->wave - 1;
                $won += $e->lives > 0 ? 1 : 0;
            }
            sort($waves);
            $this->line(sprintf('%-12s held median %2d  (min %2d, max %2d)  won %d/%d', $champion, $waves[intdiv(count($waves), 2)], $waves[0], end($waves), $won, count($waves)));
        }

        return self::SUCCESS;
    }

    /** The balance sim: the same Champion and seeds with each standard layout, so a funnel or a full enclosure can be seen not to win outright. */
    private function layouts(UnitRegistry $units, SiegeRules $rules): int
    {
        $champion = $this->option('only') ?: 'warden';
        $this->line("Layouts, {$champion}, {$this->option('runs')} runs each:");
        foreach (['normal' => 'towers on the way, no walls', 'spread' => 'towers spread round the core', 'funnel' => 'five sides walled, one open', 'thick-funnel' => 'funnel, walls reinforced', 'enclosed' => 'all six sides walled, reinforced'] as $level => $about) {
            $waves = [];
            $won = 0;
            $lives = 0;
            for ($i = 0; $i < (int) $this->option('runs'); $i++) {
                $e = new SiegeEngine((int) $this->option('seed') + $i, $champion, $units, $rules, (bool) $this->option('endless'));
                $bot = new SiegeBot($level);
                while (! $e->isFinished()) {
                    $bot->act($e);
                }
                $waves[] = $e->held();
                $won += $e->lives > 0 ? 1 : 0;
                $lives += $e->lives;
            }
            sort($waves);
            $this->line(sprintf('  %-13s median %2d  min %2d  won %d/%d  lives left %4.1f   (%s)', $level, $waves[intdiv(count($waves), 2)], $waves[0], $won, count($waves), $lives / count($waves), $about));
        }

        return self::SUCCESS;
    }
}
