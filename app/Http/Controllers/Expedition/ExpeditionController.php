<?php

namespace App\Http\Controllers\Expedition;

use App\Game\Engine\RuleViolation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Expedition\ExpeditionActionRequest;
use App\Http\Requests\Expedition\ExpeditionStartRequest;
use App\Models\Game;
use App\Models\Seat;
use App\Services\Expedition\ExpeditionView;
use App\Services\Game\GameService;
use App\Services\Game\SeatResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Expedition: choose a Champion, set out, and play the run (only its owner may act; anyone with the link may watch). */
class ExpeditionController extends Controller
{
    public function __construct(private readonly GameService $games, private readonly SeatResolver $seats, private readonly ExpeditionView $views) {}

    public function index(Request $request): Response
    {
        $mine = $request->user() === null ? [] : Seat::query()->where('user_id', $request->user()->id)
            ->whereHas('game', fn ($q) => $q->where('game_type', Game::TYPE_EXPEDITION))->with('game')->latest('id')->limit(10)->get()
            ->map(fn (Seat $s) => [
                'uuid' => $s->game->uuid, 'status' => $s->game->status, 'won' => $s->game->status === Game::FINISHED ? $s->game->winner_seat === 1 : null,
                'champion' => $s->champion, 'when' => $s->game->updated_at?->diffForHumans(),
            ])->all();

        return Inertia::render('Expedition/Index', ['champions' => $this->views->champions(), 'mine' => $mine]);
    }

    public function start(ExpeditionStartRequest $request): RedirectResponse
    {
        [$game, $seat] = $this->games->startExpedition($request->user()->name ?? 'You', $request->user(), $request->validated('champion'));
        $this->seats->remember($game, $seat);

        return redirect()->route('expedition.show', $game);
    }

    public function show(Request $request, Game $game): Response
    {
        abort_unless($game->game_type === Game::TYPE_EXPEDITION, 404);

        return Inertia::render('Expedition/Play', ['expedition' => $this->views->for($game, $this->seats->resolve($request, $game))]);
    }

    public function act(ExpeditionActionRequest $request, Game $game): RedirectResponse
    {
        abort_unless($game->game_type === Game::TYPE_EXPEDITION, 404);
        $seat = $this->seats->resolve($request, $game) ?? abort(403);
        try {
            $this->games->act($game, $seat, $request->validated());
        } catch (RuleViolation $e) {
            return back()->withErrors(['action' => $e->getMessage()]);
        }

        return back();
    }
}
