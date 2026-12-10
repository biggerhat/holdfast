<?php

namespace App\Http\Controllers;

use App\Models\Game;
use App\Models\Seat;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class StatsController extends Controller
{
    public function __invoke(Request $request): Response
    {
        // finished matches between people (no bots, no practice): how each part of a deck has done
        $rows = Seat::query()
            ->join('games', 'games.id', '=', 'seats.game_id')
            ->where('games.game_type', Game::TYPE_HOLDFAST)->where('games.status', Game::FINISHED)->where('games.practice', false)->where('seats.is_bot', false)->whereNotNull('games.winner_seat')
            ->get(['seats.number', 'seats.champion', 'seats.coach', 'seats.sponsor', 'seats.user_id', 'games.winner_seat', 'games.team_mode']);

        $tally = function (string $field) use ($rows): array {
            $out = [];
            foreach ($rows as $r) {
                $out[$r->{$field}] ??= ['id' => $r->{$field}, 'games' => 0, 'wins' => 0];
                $out[$r->{$field}]['games']++;
                $out[$r->{$field}]['wins'] += ($r->team_mode ? $r->winner_seat % 2 === $r->number % 2 : $r->winner_seat === $r->number) ? 1 : 0;
            }
            $out = array_values($out);
            usort($out, fn ($a, $b) => $b['games'] <=> $a['games']);

            return $out;
        };

        $me = $request->user();
        $mine = null;
        if ($me) {
            $mySeats = $rows->where('user_id', $me->id);
            $mine = [
                'name' => $me->name,
                'rating' => $me->rating,
                'rated_games' => $me->rated_games,
                'rated_wins' => $me->rated_wins,
                'games' => $mySeats->count(),
                'wins' => $mySeats->filter(fn ($r) => ($r->team_mode ? $r->winner_seat % 2 === $r->number % 2 : $r->winner_seat === $r->number))->count(),
            ];
        }

        return Inertia::render('Stats', [
            'champions' => $tally('champion'),
            'coaches' => $tally('coach'),
            'sponsors' => $tally('sponsor'),
            'matches' => Game::query()->where('game_type', Game::TYPE_HOLDFAST)->where('status', Game::FINISHED)->where('practice', false)->count(),
            'leaderboard' => User::query()->where('rated_games', '>', 0)->orderByDesc('rating')->limit(20)->get(['id', 'name', 'rating', 'rated_games', 'rated_wins'])->all(),
            'mine' => $mine,
            'names' => $this->names(),
        ]);
    }

    /** @return array<string, string> id => display name, for Champions, Coaches and Sponsors */
    private function names(): array
    {
        $out = [];
        $data = json_decode((string) file_get_contents(resource_path('game/components.json')), true);
        foreach (['champions', 'coaches', 'sponsors'] as $kind) {
            foreach ($data[$kind] as $c) {
                $out[$c['id']] = $c['name'];
            }
        }

        return $out;
    }
}
