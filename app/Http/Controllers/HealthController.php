<?php

namespace App\Http\Controllers;

use App\Models\Game;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;

/** Uptime probe: also reports an overdue slow game or a silent scheduler. */
class HealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $tick = Cache::get('holdfast.async_tick_at');
        $slow = Game::query()->where('status', Game::ACTIVE)->where('turn_hours', '>', 0)->count();
        $overdue = Game::query()->where('status', Game::ACTIVE)->where('turn_hours', '>', 0)->where('turn_deadline', '<', now()->subMinutes(15))->count();
        $age = $tick === null ? null : now()->timestamp - $tick;
        // the scheduler matters only while slow games exist: it is what plays on for anyone who ran out of time
        $ok = $slow === 0 || ($age !== null && $age < 900 && $overdue === 0);

        return response()->json(['ok' => $ok, 'slow_games' => $slow, 'overdue' => $overdue, 'scheduler_seconds_ago' => $age], $ok ? 200 : 503);
    }
}
