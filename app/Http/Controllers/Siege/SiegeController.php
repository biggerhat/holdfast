<?php

namespace App\Http\Controllers\Siege;

use App\Game\Engine\RuleViolation;
use App\Game\Siege\SiegeEngine;
use App\Game\Siege\SiegeRules;
use App\Http\Controllers\Controller;
use App\Http\Requests\Siege\SiegeActionRequest;
use App\Models\Game;
use App\Models\Seat;
use App\Services\Game\GameService;
use App\Services\Game\SeatResolver;
use App\Services\Siege\SiegeView;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Siege: the start page (pick a Champion, your sieges, the best ones) and a siege being played. */
class SiegeController extends Controller
{
    public function __construct(private readonly GameService $games, private readonly SeatResolver $seats, private readonly SiegeView $views) {}

    public function index(Request $request): Response
    {
        $rules = SiegeRules::default();
        $mine = $request->user() === null ? [] : Seat::query()->where('user_id', $request->user()->id)
            ->whereHas('game', fn ($q) => $q->where('game_type', Game::TYPE_SIEGE))->with('game')->latest('id')->limit(10)->get()
            ->map(fn (Seat $s) => ['uuid' => $s->game->uuid, 'champion' => $this->views->championName((string) $s->champion), 'held' => (int) $s->game->score, 'finished' => $s->game->status === Game::FINISHED, 'won' => $s->game->winner_seat === 1, 'endless' => $s->game->mode === 'endless'])->all();
        $best = fn (string $mode) => Game::query()->where('game_type', Game::TYPE_SIEGE)->where('mode', $mode)->where('status', Game::FINISHED)->whereNotNull('score')
            ->whereHas('seats', fn ($q) => $q->whereNotNull('user_id'))->with(['seats.user'])
            ->orderByDesc('score')->orderBy('updated_at')->limit(10)->get()
            ->map(fn (Game $g) => ['name' => $g->seats->first()->user->name ?? '', 'champion' => $this->views->championName((string) $g->seats->first()?->champion), 'held' => (int) $g->score, 'won' => $g->winner_seat === 1])->all();

        return Inertia::render('Siege/Index', [
            'champions' => $this->views->champions(),
            'catalogue' => array_map(fn (array $s) => ['name' => $s['name'], 'text' => $s['text'], 'levels' => $s['levels']], $rules->d['structures']),
            'rules' => ['waves' => $rules->waves(), 'lives' => (int) $rules->d['lives'], 'gold' => (int) $rules->d['gold'], 'wave_bonus' => (int) $rules->d['wave_bonus']],
            'mine' => $mine,
            'best' => $best('standard'),
            'best_endless' => $best('endless'),
        ]);
    }

    public function start(Request $request): RedirectResponse
    {
        $chosen = $request->validate(['champion' => ['required', Rule::in(SiegeRules::default()->championIds())], 'endless' => ['sometimes', 'boolean']]);
        [$game, $seat] = $this->games->startSiege($request->user()->name ?? 'You', $request->user(), $chosen['champion'], endless: (bool) ($chosen['endless'] ?? false));
        $this->seats->remember($game, $seat);

        return redirect()->route('siege.show', $game);
    }

    public function show(Request $request, Game $game): Response
    {
        $seat = $this->seatOf($request, $game);
        $this->seats->remember($game, $seat);
        $engine = $this->games->engine($game);
        assert($engine instanceof SiegeEngine);

        return Inertia::render('Siege/Play', ['siege' => $this->views->for($game, $engine)]);
    }

    public function act(SiegeActionRequest $request, Game $game): RedirectResponse
    {
        $seat = $this->seatOf($request, $game);
        try {
            $this->games->act($game, $seat, $request->validated());
        } catch (RuleViolation $e) {
            return back()->withErrors(['action' => $e->getMessage()]);
        }

        return back();
    }

    private function seatOf(Request $request, Game $game): Seat
    {
        abort_unless($game->game_type === Game::TYPE_SIEGE, 404);

        return $this->seats->resolve($request, $game) ?? abort(403);
    }
}
