<?php

namespace App\Http\Controllers\Gauntlet;

use App\Game\Engine\RuleViolation;
use App\Game\Gauntlet\Battle\Arena;
use App\Game\Gauntlet\Run\Daily;
use App\Game\Gauntlet\Run\Picks;
use App\Game\Gauntlet\Run\Rules;
use App\Game\Gauntlet\Run\RunEngine;
use App\Http\Controllers\Controller;
use App\Http\Requests\Gauntlet\GauntletActionRequest;
use App\Models\Game;
use App\Models\Seat;
use App\Services\Game\GameService;
use App\Services\Game\SeatResolver;
use App\Services\Gauntlet\RunReport;
use App\Services\Gauntlet\RunView;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Solo auto-battler runs. A run is a game row of type gauntlet with one seat, held by a cookie like any Holdfast seat. */
class RunController extends Controller
{
    public function __construct(private readonly GameService $games, private readonly SeatResolver $seats, private readonly RunView $views) {}

    public function start(Request $request, Picks $picks): RedirectResponse
    {
        $chosen = $request->validate([
            'commander' => ['required', Rule::in($picks->ids('commanders'))],
            'coach' => ['required', Rule::in($picks->ids('coaches'))],
            'sponsor' => ['required', Rule::in($picks->ids('sponsors'))],
            'turn_hours' => ['nullable', Rule::in([0, 24, 72])],
            'difficulty' => ['nullable', Rule::in(array_keys(Rules::DIFFICULTIES))],
        ]);
        [$game, $seat] = $this->games->startRun($request->user()?->name ?? 'You', $request->user(), picks: Arr::only($chosen, ['commander', 'coach', 'sponsor']), turnHours: (int) ($chosen['turn_hours'] ?? 0), difficulty: $chosen['difficulty'] ?? null);
        $this->seats->remember($game, $seat);
        Cookie::queue('gauntlet_run', $game->uuid, SeatResolver::COOKIE_DAYS * 24 * 60);

        return redirect()->route('gauntlet.runs.show', $game);
    }

    /** Play the day's run: everyone gets the same seed, team and table. A signed-in player has one try a day and goes back to it. */
    public function daily(Request $request): RedirectResponse
    {
        $date = Daily::today();
        $user = $request->user();
        if ($user !== null && ($existing = Game::dailyRunOf($user->id, $date)) !== null) {
            return redirect()->route('gauntlet.runs.show', $existing);
        }
        [$game, $seat] = $this->games->startRun($user->name ?? 'You', $user, daily: $date);
        $this->seats->remember($game, $seat);
        Cookie::queue('gauntlet_run', $game->uuid, SeatResolver::COOKIE_DAYS * 24 * 60);

        return redirect()->route('gauntlet.runs.show', $game);
    }

    public function show(Request $request, Game $game): Response|RedirectResponse
    {
        $seat = $this->seatOf($request, $game);
        $this->seats->remember($game, $seat);
        $run = $this->games->engine($game);
        assert($run instanceof RunEngine);

        return Inertia::render('Gauntlet/Run', [
            'uuid' => $game->uuid,
            'deadline' => $game->turn_deadline?->toIso8601String(),
            'run' => $this->views->for($run),
            'units' => $this->views->catalogue(),
            'traitInfo' => $this->views->traitNames(),
            'picks' => $this->views->picks(app(Picks::class)),
            'cells' => $this->cells(),
            // the last fight is large, so it comes only when asked for (after "ready", or to watch it again)
            'lastFight' => Inertia::optional(fn () => $this->lastFight($game)),
        ]);
    }

    public function act(GauntletActionRequest $request, Game $game): RedirectResponse
    {
        $seat = $this->seatOf($request, $game);

        try {
            $this->games->act($game, $seat, $request->validated());
        } catch (RuleViolation $e) {
            return back()->withErrors(['action' => $e->getMessage()]);
        }

        return back();
    }

    /** A finished run as JSON (`RunReport`): anyone with its link may read it, a run still going is not shown. */
    public function report(Game $game, RunReport $report): JsonResponse
    {
        abort_unless($game->game_type === Game::TYPE_GAUNTLET && $game->status === Game::FINISHED, 404);

        return response()->json($report->for($game));
    }

    /** The latest finished runs, to find one to report on. */
    public function recent(RunReport $report): JsonResponse
    {
        return response()->json(['runs' => $report->recent()]);
    }

    private function seatOf(Request $request, Game $game): Seat
    {
        abort_unless($game->game_type === Game::TYPE_GAUNTLET, 404);

        return $this->seats->resolve($request, $game) ?? abort(403);
    }

    /** @return ?array<string, mixed> */
    private function lastFight(Game $game): ?array
    {
        $event = $game->events()->where('type', 'fight')->orderByDesc('id')->first();
        if ($event === null) {
            return null;
        }
        $data = $event->data;
        // what the round paid, for a real fight: the round event follows the fight
        if ($event->type === 'fight') {
            $round = $game->events()->where('type', 'round')->where('id', '>', $event->id)->orderBy('id')->first();
            $data['income'] = $round?->data['income'] ?? null;
        }

        return $data;
    }

    /** @return list<array{key: string, q: int, r: int, terrain: string}> */
    private function cells(): array
    {
        $map = Arena::standard();

        return array_map(fn ($hex) => ['key' => $hex->key(), 'q' => $hex->q, 'r' => $hex->r, 'terrain' => $map->terrainAt($hex)->value], $map->grid->cells());
    }
}
