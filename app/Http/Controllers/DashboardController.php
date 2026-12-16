<?php

namespace App\Http\Controllers;

use App\Game\Cards\CardRegistry;
use App\Models\Game;
use App\Models\GauntletResult;
use App\Models\Seat;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** A signed-in player's home: their Holdfast matches, record per Champion, other games, rating and Gauntlet summary. */
class DashboardController extends Controller
{
    public function __invoke(Request $request, CardRegistry $registry): Response
    {
        $user = $request->user();

        // puzzles have their own page (with what you have solved): they would bury the real matches here
        $matches = Seat::query()
            ->where('user_id', $user->id)
            ->whereHas('game', fn ($q) => $q->where('game_type', Game::TYPE_HOLDFAST)->whereNull('puzzle'))
            ->with('game')->latest('id')->limit(30)->get()
            ->map(fn (Seat $s) => [
                'uuid' => $s->game->uuid,
                'status' => $s->game->status,
                'practice' => (bool) $s->game->practice,
                'result' => $s->game->status === Game::FINISHED ? ($s->game->seatWon($s->number) ? 'won' : 'lost') : null,
                'your_move' => $s->game->status === Game::ACTIVE && $s->game->deadline_actor !== null && intdiv($s->game->deadline_actor, 2) === $s->number,
                'slow' => $s->game->turn_hours > 0,
                'champion' => $s->champion,
                'map' => $s->game->map,
                'when' => $s->game->updated_at?->diffForHumans(),
            ])->all();

        // how this player has done with each Champion, from finished matches against people
        $record = [];
        Seat::query()->where('user_id', $user->id)
            ->whereHas('game', fn ($q) => $q->where('game_type', Game::TYPE_HOLDFAST)->where('status', Game::FINISHED)->where('practice', false))
            ->with('game')->get()
            ->each(function (Seat $s) use (&$record) {
                $record[$s->champion] ??= ['champion' => $s->champion, 'games' => 0, 'wins' => 0];
                $record[$s->champion]['games']++;
                $record[$s->champion]['wins'] += $s->game->seatWon($s->number) ? 1 : 0;
            });
        usort($record, fn ($a, $b) => $b['games'] <=> $a['games']);

        // the other games: Skirmish, Expedition and Siege, newest first
        $routes = [Game::TYPE_SKIRMISH => 'skirmish.show', Game::TYPE_EXPEDITION => 'expedition.show', Game::TYPE_SIEGE => 'siege.show', Game::TYPE_TABLE => 'gauntlet.tables.show'];
        $others = Seat::query()
            ->where('user_id', $user->id)
            ->whereHas('game', fn ($q) => $q->whereIn('game_type', array_keys($routes)))
            ->with('game')->latest('id')->limit(12)->get()
            ->map(fn (Seat $s) => [
                'type' => $s->game->game_type,
                'href' => route($routes[$s->game->game_type], $s->game),
                'status' => $s->game->status,
                'result' => $this->result($s),
                'score' => $s->game->game_type === Game::TYPE_SIEGE ? $s->game->score : null,
                // a Gauntlet table: where you finished of the eight
                'place' => $this->placement($s),
                'champion' => $s->game->game_type === Game::TYPE_SKIRMISH ? null : $s->champion,
                'when' => $s->game->updated_at?->diffForHumans(),
            ])->all();

        return Inertia::render('Dashboard', [
            'others' => $others,
            'matches' => $matches,
            'record' => $record,
            'names' => collect($registry->componentSummaries('champions'))->pluck('name', 'id'),
            'rating' => ['value' => $user->rating, 'games' => $user->rated_games, 'wins' => $user->rated_wins],
            'gauntlet' => GauntletResult::summary($user->id, 5, true),
        ]);
    }

    /** How a finished game went for this seat: won, lost or (a Skirmish nobody won) draw. */
    private function result(Seat $s): ?string
    {
        if ($s->game->status !== Game::FINISHED) {
            return null;
        }
        if ($s->game->winner_seat === $s->number) {
            return 'won';
        }

        return $s->game->winner_seat === null && $s->game->game_type === Game::TYPE_SKIRMISH ? 'draw' : 'lost';
    }

    /** Where this seat finished of the eight at a finished Gauntlet table. */
    private function placement(Seat $s): ?int
    {
        if ($s->game->game_type !== Game::TYPE_TABLE || $s->game->status !== Game::FINISHED) {
            return null;
        }

        return collect($s->game->state['entrants'] ?? [])->firstWhere('seat', $s->number)['placement'] ?? null;
    }
}
