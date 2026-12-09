<?php

namespace App\Services\Game;

use App\Models\Game;
use App\Models\User;

/**
 * Elo-style ratings for signed-in people. Only a finished, non-practice match with at least two signed-in humans counts:
 * the winner beats every other signed-in human, and everyone else is left alone (no one loses points to a bot or a guest).
 */
class RatingService
{
    public const K = 24;

    public const START = 1000;

    public function record(Game $game): void
    {
        if ($game->status !== Game::FINISHED || $game->practice || $game->team_mode || $game->rated_at !== null || $game->winner_seat === null) {
            return;
        }
        $seats = $game->seats()->where('is_bot', false)->whereNotNull('user_id')->get();
        $game->forceFill(['rated_at' => now()])->save();
        $winner = $seats->firstWhere('number', $game->winner_seat);
        if ($winner === null || $seats->count() < 2) {
            return;
        }
        $users = User::query()->whereIn('id', $seats->pluck('user_id'))->get()->keyBy('id');
        $before = $users->map(fn (User $u) => $u->rating)->all();
        $delta = array_fill_keys($users->keys()->all(), 0.0);
        foreach ($seats as $seat) {
            if ($seat->number === $winner->number || $seat->user_id === $winner->user_id) {
                continue;
            }
            $expected = self::expected($before[$winner->user_id], $before[$seat->user_id]);
            $change = self::K * (1 - $expected) / max(1, $seats->count() - 1);
            $delta[$winner->user_id] += $change;
            $delta[$seat->user_id] -= $change;
        }
        foreach ($users as $id => $user) {
            $user->rating = max(100, (int) round($user->rating + $delta[$id]));
            $user->rated_games++;
            $user->rated_wins += $id === $winner->user_id ? 1 : 0;
            $user->save();
        }
    }

    /** The chance that a player rated $a beats one rated $b. */
    public static function expected(int $a, int $b): float
    {
        return 1 / (1 + 10 ** (($b - $a) / 400));
    }
}
