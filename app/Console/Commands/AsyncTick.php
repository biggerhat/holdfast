<?php

namespace App\Console\Commands;

use App\Models\Game;
use App\Services\Game\GameService;
use Illuminate\Console\Command;

class AsyncTick extends Command
{
    protected $signature = 'holdfast:async-tick';

    protected $description = 'Play on for anyone in a slow-paced game whose time has run out';

    public function handle(GameService $games): int
    {
        $played = 0;
        Game::query()->where('status', Game::ACTIVE)->where('turn_hours', '>', 0)->whereNotNull('turn_deadline')->where('turn_deadline', '<=', now())->each(function (Game $game) use ($games, &$played) {
            $played += $games->autopilot($game) ? 1 : 0;
        });
        $this->info("{$played} game(s) played on.");

        return self::SUCCESS;
    }
}
