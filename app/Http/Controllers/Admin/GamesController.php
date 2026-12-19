<?php

namespace App\Http\Controllers\Admin;

use App\Models\Game;
use App\Services\Admin\Monitor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class GamesController extends AdminController
{
    public function index(Request $request, Monitor $monitor): Response
    {
        $f = $request->validate([
            'type' => ['nullable', Rule::in(array_keys(Monitor::TYPES))],
            'status' => ['nullable', Rule::in([Game::LOBBY, Game::ACTIVE, Game::DRAFTING, Game::DEPLOYING, Game::FINISHED])],
            'q' => ['nullable', 'string', 'max:60'],
            'stuck' => ['nullable', 'boolean'],
        ]);
        $query = ! empty($f['stuck']) ? $monitor->stuckQuery() : Game::query();
        $query->when($f['type'] ?? null, fn ($q, $v) => $q->where('game_type', $v))
            ->when($f['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when(trim((string) ($f['q'] ?? '')) !== '', function ($q) use ($f) {
                $term = trim((string) $f['q']);
                $q->where(fn ($w) => $w->where('uuid', 'like', "{$term}%")->orWhereHas('seats', fn ($s) => $s->where('name', 'like', "%{$term}%")));
            });
        $page = $query->with('seats:id,game_id,number,name,is_bot,user_id')->latest('updated_at')->paginate(25)->withQueryString();

        return Inertia::render('Admin/Games', [
            'games' => $this->paged($page, fn (Game $g) => $this->row($g)),
            'filters' => ['type' => $f['type'] ?? '', 'status' => $f['status'] ?? '', 'q' => $f['q'] ?? '', 'stuck' => ! empty($f['stuck'])],
            'types' => Monitor::TYPES,
            'stuck_hours' => Monitor::STUCK_HOURS,
        ]);
    }

    public function show(Game $game): Response
    {
        $game->load('seats.user:id,name');

        return Inertia::render('Admin/Game', [
            'game' => [
                ...$this->row($game),
                'rules' => $game->rules, 'turn_hours' => $game->turn_hours, 'turn_deadline' => $game->turn_deadline?->toIso8601String(), 'practice' => (bool) $game->practice,
                'puzzle' => $game->puzzle, 'winner_seat' => $game->winner_seat, 'score' => $game->score, 'state_kb' => round(strlen((string) json_encode($game->state)) / 1024, 1),
                'seats' => $game->seats->map(fn ($s) => [
                    'number' => $s->number, 'name' => $s->name, 'is_bot' => $s->is_bot, 'bot_level' => $s->bot_level, 'champion' => $s->champion, 'coach' => $s->coach,
                    'sponsor' => $s->sponsor, 'user' => $s->user ? ['id' => $s->user->id, 'name' => $s->user->name] : null,
                ])->values(),
                'events' => $game->events()->latest('id')->limit(30)->get()->map(fn ($e) => ['version' => $e->version, 'type' => $e->type, 'data' => mb_substr((string) json_encode($e->data), 0, 300)])->values(),
                'event_count' => $game->events()->count(),
            ],
            'watchable' => $game->game_type === Game::TYPE_HOLDFAST && $game->status !== Game::LOBBY,
        ]);
    }

    /** End a game that cannot go on (no winner, no rating). */
    public function finish(Request $request, Game $game): RedirectResponse
    {
        if ($game->status !== Game::FINISHED) {
            $game->forceFill(['status' => Game::FINISHED, 'turn_deadline' => null, 'pending_until' => null, 'deadline_actor' => null, 'version' => $game->version + 1])->save();
            $this->log($request, 'game.finish', "Ended game {$game->uuid} ({$game->game_type}) by hand", "game:{$game->uuid}");
        }

        return back()->with('status', 'The game was ended.');
    }

    public function destroy(Request $request, Game $game): RedirectResponse
    {
        $this->log($request, 'game.delete', "Deleted game {$game->uuid} ({$game->game_type}, {$game->status})", "game:{$game->uuid}");
        $game->delete();

        return redirect()->route('admin.games')->with('status', 'The game was deleted.');
    }

    /** @return array<string, mixed> */
    private function row(Game $g): array
    {
        return [
            'uuid' => $g->uuid, 'type' => $g->game_type, 'type_name' => Monitor::TYPES[$g->game_type] ?? $g->game_type, 'mode' => $g->mode, 'status' => $g->status, 'version' => $g->version,
            'players' => $g->seats->map(fn ($s) => ['name' => $s->name, 'bot' => (bool) $s->is_bot, 'user_id' => $s->user_id])->values(),
            'created_at' => $g->created_at?->toIso8601String(), 'updated_at' => $g->updated_at?->toIso8601String(),
        ];
    }
}
