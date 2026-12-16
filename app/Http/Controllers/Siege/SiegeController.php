<?php

namespace App\Http\Controllers\Siege;

use App\Game\Engine\RuleViolation;
use App\Game\Siege\Daily;
use App\Game\Siege\SiegeEngine;
use App\Game\Siege\SiegeRules;
use App\Game\Siege\Weekly;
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
            'daily' => $this->daily($request),
            'weekly' => $this->weekly($request),
        ]);
    }

    /** Today's siege: the Champion, the player's try (if any) and today's board. */
    private function daily(Request $request): array
    {
        $date = Daily::today();
        $row = fn (Game $g) => ['name' => $g->seats->first()->user->name ?? '', 'held' => (int) $g->score, 'kills' => (int) ($g->state['kills'] ?? 0), 'won' => $g->winner_seat === 1];
        $from = now('UTC')->startOfDay();
        $board = Game::query()->where('game_type', Game::TYPE_SIEGE)->where('mode', 'daily')->where('status', Game::FINISHED)->whereNotNull('score')
            ->where('created_at', '>=', $from)->where('created_at', '<', $from->copy()->addDay())->whereHas('seats', fn ($q) => $q->whereNotNull('user_id'))->with('seats.user')->get()
            ->filter(fn (Game $g) => ($g->state['daily'] ?? null) === $date)->map($row)
            ->sortBy([['held', 'desc'], ['kills', 'desc']])->values()->take(10)->all();
        $mine = $request->user() === null ? null : Game::dailySiegeOf($request->user()->id, $date);

        return [
            'date' => $date, 'champion' => $this->views->championName(Daily::champion($date)), 'board' => $board,
            'mine' => $mine === null ? null : ['uuid' => $mine->uuid, 'finished' => $mine->status === Game::FINISHED, 'held' => (int) $mine->score],
            'streak' => $request->user() === null ? 0 : Game::dailyStreak($request->user()->id),
        ];
    }

    /** This week's siege: its twist, the player's tries and the week's best. */
    private function weekly(Request $request): array
    {
        $week = Weekly::week();
        $from = now('UTC')->startOfWeek();
        $best = Game::query()->where('game_type', Game::TYPE_SIEGE)->where('mode', 'weekly')->where('status', Game::FINISHED)->whereNotNull('score')
            ->where('created_at', '>=', $from)->where('created_at', '<', $from->copy()->addWeek())->whereHas('seats', fn ($q) => $q->whereNotNull('user_id'))->with('seats.user')->get()
            ->filter(fn (Game $g) => ($g->state['weekly'] ?? null) === $week)
            ->groupBy(fn (Game $g) => $g->seats->first()?->user_id)
            ->map(fn ($tries) => $tries->sortBy([['score', 'desc'], ['state.kills', 'desc']])->first())
            ->map(fn (Game $g) => ['name' => $g->seats->first()->user->name ?? '', 'champion' => $this->views->championName((string) $g->seats->first()?->champion), 'held' => (int) $g->score, 'kills' => (int) ($g->state['kills'] ?? 0), 'won' => $g->winner_seat === 1])
            ->sortBy([['held', 'desc'], ['kills', 'desc']])->values()->take(10)->all();
        $tries = $request->user() === null ? collect() : Game::weeklySiegesOf($request->user()->id, $week);
        $challenge = Weekly::challenge($week);

        return [
            'week' => $week, 'name' => $challenge['name'], 'text' => $challenge['text'], 'board' => $best, 'tries_left' => max(0, Weekly::TRIES - $tries->count()),
            'tries' => $tries->map(fn (Game $g) => ['uuid' => $g->uuid, 'finished' => $g->status === Game::FINISHED, 'held' => (int) $g->score])->all(),
        ];
    }

    /** Begin a try at this week's siege (a few a week, signed in), with the Champion the player picks. */
    public function startWeekly(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_if($user === null, 403, 'Sign in to play the weekly siege.');
        $chosen = $request->validate(['champion' => ['required', Rule::in(SiegeRules::default()->championIds())]]);
        $week = Weekly::week();
        if (Game::weeklySiegesOf($user->id, $week)->count() >= Weekly::TRIES) {
            return back()->withErrors(['weekly' => 'You have used this week\'s tries.']);
        }
        [$game, $seat] = $this->games->startSiege($user->name, $user, $chosen['champion'], weekly: $week);
        $this->seats->remember($game, $seat);

        return redirect()->route('siege.show', $game);
    }

    /** Begin a co-op siege: it starts at once, and the partner joins from the link on the page. */
    public function startCoop(Request $request): RedirectResponse
    {
        $chosen = $request->validate(['champion' => ['required', Rule::in(SiegeRules::default()->championIds())]]);
        [$game, $seat] = $this->games->startSiege($request->user()->name ?? 'You', $request->user(), $chosen['champion'], coop: true);
        $this->seats->remember($game, $seat);

        return redirect()->route('siege.show', $game);
    }

    /** The page a partner lands on from the invite link. */
    public function joinForm(Request $request, Game $game): Response|RedirectResponse
    {
        abort_unless($game->game_type === Game::TYPE_SIEGE && $game->mode === 'coop', 404);
        if ($this->seats->resolve($request, $game) !== null) {
            return redirect()->route('siege.show', $game);
        }
        $host = $game->seats()->where('number', 1)->first();

        return Inertia::render('Siege/Join', [
            'uuid' => $game->uuid, 'host' => $host->name ?? 'Someone',
            'open' => $game->status === Game::ACTIVE && $game->seats()->count() < 2,
            'wave' => (int) ($game->state['wave'] ?? 0),
            'name' => $request->user()->name ?? '',
            'champions' => array_map(fn (array $c) => ['id' => $c['id'], 'name' => $c['name'], 'text' => $c['text']], $this->views->champions()),
            'taken' => (string) $game->seats()->where('number', 1)->value('champion'),
        ]);
    }

    public function join(Request $request, Game $game): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:30'], 'champion' => ['required', Rule::in(SiegeRules::default()->championIds())]]);
        abort_unless($game->game_type === Game::TYPE_SIEGE && $game->mode === 'coop', 404);
        $seat = $this->games->joinSiege($game, $data['name'], $request->user(), $data['champion']);
        if ($seat === null) {
            return back()->withErrors(['name' => 'That siege already has two defenders.']);
        }
        $this->seats->remember($game, $seat);

        return redirect()->route('siege.show', $game);
    }

    /** Begin today's siege, or go back to the one already begun: one try a day, for signed-in players. */
    public function startDaily(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_if($user === null, 403, 'Sign in to play the daily siege.');
        $date = Daily::today();
        $game = Game::dailySiegeOf($user->id, $date);
        if ($game === null) {
            [$game, $seat] = $this->games->startSiege($user->name, $user, Daily::champion($date), daily: $date);
            $this->seats->remember($game, $seat);
        }

        return redirect()->route('siege.show', $game);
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

        return Inertia::render('Siege/Play', [
            'siege' => $this->views->for($game, $engine, $seat->number),
            // the map and the structure list never change during a siege: sent once, not with every action
            'board' => Inertia::once(fn () => $this->views->board($engine)),
            'catalogue' => Inertia::once(fn () => $this->views->catalogue($engine)),
        ]);
    }

    /** A finished siege's result, for anyone with the link (nothing private on it). */
    public function result(Game $game): Response
    {
        abort_unless($game->game_type === Game::TYPE_SIEGE && $game->status === Game::FINISHED, 404);
        $engine = $this->games->engine($game);
        assert($engine instanceof SiegeEngine);

        return Inertia::render('Siege/Result', ['result' => $this->views->result($game->loadMissing('seats.user'), $engine)]);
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
