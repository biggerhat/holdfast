<?php

namespace App\Console\Commands;

use App\Models\Game;
use App\Services\Game\GameService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class GauntletTableTick extends Command
{
    protected $signature = 'gauntlet:table-tick';

    protected $description = 'Close the shop of any Gauntlet table whose timer has run out (and collect fights nobody watched)';

    public function handle(GameService $games): int
    {
        Cache::forever('holdfast.table_tick_at', now()->timestamp);
        $moved = 0;
        Game::query()->where('game_type', Game::TYPE_TABLE)->where('status', Game::ACTIVE)->whereNotNull('turn_deadline')->where('turn_deadline', '<=', now())
            ->each(function (Game $game) use ($games, &$moved) {
                $moved += $games->advanceTable($game) ? 1 : 0;
            });
        $this->info("{$moved} table(s) moved on.");

        return self::SUCCESS;
    }
}
