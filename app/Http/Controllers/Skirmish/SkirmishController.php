<?php

namespace App\Http\Controllers\Skirmish;

use App\Game\Engine\RuleViolation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Skirmish\SkirmishActionRequest;
use App\Http\Requests\Skirmish\SkirmishTeamRequest;
use App\Models\Game;
use App\Models\Seat;
use App\Services\Game\GameService;
use App\Services\Game\SeatResolver;
use App\Services\Skirmish\SkirmishView;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Skirmish: pick three Champions and an opponent, play, or join a friend's skirmish by its link. */
class SkirmishController extends Controller
{
    public function __construct(private readonly GameService $games, private readonly SeatResolver $seats, private readonly SkirmishView $views) {}

    public function index(Request $request): Response
    {
        $mine = $request->user() === null ? [] : Seat::query()->where('user_id', $request->user()->id)
            ->whereHas('game', fn ($q) => $q->where('game_type', Game::TYPE_SKIRMISH))->with('game')->latest('id')->limit(10)->get()
            ->map(fn (Seat $s) => ['uuid' => $s->game->uuid, 'status' => $s->game->status, 'won' => $s->game->status === Game::FINISHED ? $s->game->winner_seat === $s->number : null, 'when' => $s->game->updated_at?->diffForHumans()])->all();

        return Inertia::render('Skirmish/Index', ['champions' => $this->views->champions(), 'mine' => $mine]);
    }

    public function start(SkirmishTeamRequest $request): RedirectResponse
    {
        [$game, $seat] = $this->games->startSkirmish($request->user()->name ?? 'You', $request->user(), array_values($request->validated('team')), $request->validated('opponent') ?? 'normal');
        $this->seats->remember($game, $seat);

        return redirect()->route('skirmish.show', $game);
    }

    public function show(Request $request, Game $game): Response
    {
        abort_unless($game->game_type === Game::TYPE_SKIRMISH, 404);
        $seat = $this->seats->resolve($request, $game);
        if ($seat !== null) {
            $this->seats->remember($game, $seat);
        }

        return Inertia::render('Skirmish/Play', [
            'skirmish' => $this->views->for($game, $seat),
            // someone with the link and no seat, while it waits for a second player, may join with their own team
            'joinable' => $seat === null && $game->status === Game::LOBBY,
            'champions' => $seat === null && $game->status === Game::LOBBY ? $this->views->champions() : [],
        ]);
    }

    public function join(SkirmishTeamRequest $request, Game $game): RedirectResponse
    {
        abort_unless($game->game_type === Game::TYPE_SKIRMISH, 404);
        if ($this->seats->resolve($request, $game) !== null) {
            return redirect()->route('skirmish.show', $game);
        }
        $seat = $this->games->joinSkirmish($game, $request->validated('name') ?: ($request->user()->name ?? 'Guest'), $request->user(), array_values($request->validated('team')));
        if ($seat === null) {
            return back()->withErrors(['team' => 'Somebody else got there first.']);
        }
        $this->seats->remember($game, $seat);

        return redirect()->route('skirmish.show', $game);
    }

    public function act(SkirmishActionRequest $request, Game $game): RedirectResponse
    {
        abort_unless($game->game_type === Game::TYPE_SKIRMISH, 404);
        $seat = $this->seats->resolve($request, $game) ?? abort(403);
        try {
            $this->games->act($game, $seat, $request->validated());
        } catch (RuleViolation $e) {
            return back()->withErrors(['action' => $e->getMessage()]);
        }

        return back();
    }
}
