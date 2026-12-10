<?php

namespace App\Http\Controllers;

use App\Game\Cards\CardRegistry;
use App\Models\Game;
use App\Models\GauntletResult;
use App\Models\Seat;
use App\Models\User;
use Inertia\Inertia;
use Inertia\Response;

/** A player's public page: rating, record with each Champion and their recent finished matches (no email, no unfinished games). */
class PlayerController extends Controller
{
    public function show(User $user): Response
    {
        $seats = Seat::query()->where('user_id', $user->id)->with('game')->latest('id')->get()
            ->filter(fn (Seat $s) => $s->game->isHoldfast() && $s->game->status === Game::FINISHED && ! $s->game->practice);

        $record = [];
        foreach ($seats as $s) {
            $record[$s->champion] ??= ['champion' => $s->champion, 'games' => 0, 'wins' => 0];
            $record[$s->champion]['games']++;
            $record[$s->champion]['wins'] += $s->game->seatWon($s->number) ? 1 : 0;
        }
        usort($record, fn ($a, $b) => $b['games'] <=> $a['games']);

        return Inertia::render('Player', [
            'player' => [
                'id' => $user->id,
                'name' => $user->name,
                'since' => $user->created_at?->format('F Y'),
                'rating' => $user->rating,
                'rated_games' => $user->rated_games,
                'rated_wins' => $user->rated_wins,
                // 1 = best; only players with a rated match are ranked
                'rank' => $user->rated_games > 0 ? User::query()->where('rated_games', '>', 0)->where('rating', '>', $user->rating)->count() + 1 : null,
                'games' => $seats->count(),
                'wins' => $seats->filter(fn (Seat $s) => $s->game->seatWon($s->number))->count(),
            ],
            'record' => array_values($record),
            'gauntlet' => GauntletResult::summary($user->id, 10),
            'matches' => $seats->take(15)->map(fn (Seat $s) => [
                'uuid' => $s->game->uuid,
                'result' => $s->game->seatWon($s->number) ? 'won' : 'lost',
                'champion' => $s->champion,
                'when' => $s->game->updated_at?->diffForHumans(),
            ])->values()->all(),
            'names' => collect(CardRegistry::default()->componentSummaries('champions'))->pluck('name', 'id'),
            'own' => request()->user()?->is($user) ?? false,
        ]);
    }
}
