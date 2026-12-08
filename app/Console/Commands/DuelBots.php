<?php

namespace App\Console\Commands;

use App\Game\Sim\Duel;
use Illuminate\Console\Command;

class DuelBots extends Command
{
    protected $signature = 'holdfast:duel {--a= : JSON of weight overrides for bot A} {--b= : JSON of weight overrides for bot B} {--levels=normal,normal : Bot levels for A and B} {--pairs=200 : Deals; each is played twice, once each way round} {--seed=1} {--map=mixed} {--style=expand : Style of bot A (and of B unless --style-b is given)} {--style-b= : Style of bot B} {--rules= : JSON of rule overrides, e.g. {"lateSeatEnergy":1}} {--deploy : Players choose their starting tiles and the turn order is drawn}';

    protected $description = 'Play two sets of bot weights against each other on the same deals and print how many games each won (JSON)';

    public function handle(): int
    {
        [$la, $lb] = array_pad(explode(',', (string) $this->option('levels')), 2, 'normal');
        $r = Duel::run(
            json_decode((string) ($this->option('a') ?: '{}'), true) ?: [],
            json_decode((string) ($this->option('b') ?: '{}'), true) ?: [],
            (int) $this->option('pairs'),
            (int) $this->option('seed'),
            (string) $this->option('map'),
            (string) $this->option('style'),
            $this->option('style-b') ?: null,
            $la,
            $lb,
            60,
            (bool) $this->option('deploy'),
            json_decode((string) ($this->option('rules') ?: '{}'), true) ?: [],
        );
        $this->line(json_encode($r));

        return self::SUCCESS;
    }
}
