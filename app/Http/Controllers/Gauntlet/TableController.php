<?php

namespace App\Http\Controllers\Gauntlet;

use App\Game\Engine\RuleViolation;
use App\Game\Gauntlet\Battle\Arena;
use App\Game\Gauntlet\Run\Picks;
use App\Game\Gauntlet\Run\Rules;
use App\Game\Gauntlet\Table\TableEngine;
use App\Http\Controllers\Controller;
use App\Http\Requests\Gauntlet\GauntletActionRequest;
use App\Http\Requests\Gauntlet\TablePicksRequest;
use App\Models\Game;
use App\Models\Seat;
use App\Services\Game\GameService;
use App\Services\Game\SeatResolver;
use App\Services\Gauntlet\RunView;
use App\Services\Gauntlet\TableView;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Gauntlet for several people: open a table, share its link, start it when you like (made-up players fill the eight), then play it. */
class TableController extends Controller
{
    public function __construct(private readonly GameService $games, private readonly SeatResolver $seats, private readonly TableView $views, private readonly RunView $runs) {}

    /** Where a table is opened, and the tables you have. */
    public function index(Request $request, Picks $picks): Response
    {
        $mine = $request->user() === null ? [] : Seat::query()->where('user_id', $request->user()->id)
            ->whereHas('game', fn ($q) => $q->where('game_type', Game::TYPE_TABLE))->with('game')->latest('id')->limit(10)->get()
            ->map(fn (Seat $s) => ['uuid' => $s->game->uuid, 'status' => $s->game->status, 'place' => $s->game->status === Game::FINISHED ? $this->placeOf($s) : null, 'when' => $s->game->updated_at?->diffForHumans()])->all();

        return Inertia::render('Gauntlet/Tables', [
            'picks' => $this->runs->picks($picks),
            'timers' => TablePicksRequest::TIMERS,
            'difficulties' => array_keys(Rules::DIFFICULTIES),
            'max' => TableEngine::SIZE,
            'mine' => $mine,
        ]);
    }

    public function store(TablePicksRequest $request): RedirectResponse
    {
        [$game, $seat] = $this->games->startTable($request->validated('name') ?: ($request->user()->name ?? 'You'), $request->user(), $request->picks(),
            (int) ($request->validated('shop_seconds') ?? 0), $request->validated('difficulty') ?? Rules::DEFAULT_DIFFICULTY);
        $this->seats->remember($game, $seat);

        return redirect()->route('gauntlet.tables.show', $game);
    }

    public function show(Request $request, Game $game, Picks $picks): Response|RedirectResponse
    {
        $this->assertTable($game);
        $seat = $this->seats->resolve($request, $game);
        if ($seat !== null) {
            $this->seats->remember($game, $seat);
        }
        if ($game->status === Game::LOBBY) {
            return Inertia::render('Gauntlet/TableLobby', [
                'uuid' => $game->uuid,
                'version' => $game->version,
                'lobby' => $this->views->lobby($game, $seat),
                'picks' => $this->runs->picks($picks),
            ]);
        }
        if ($seat === null) {
            // anyone with the link can watch a table that is under way: standings only, nothing of anyone's shop or board
            if ($this->games->advanceTable($game)) {
                $game->refresh();
            }
            $t = $this->games->engine($game);
            assert($t instanceof TableEngine);

            return Inertia::render('Gauntlet/TableWatch', [
                'uuid' => $game->uuid,
                'version' => $game->version,
                'deadline' => $game->status === Game::ACTIVE && ! $t->over ? $this->deadlineOf($t) : null,
                'watch' => $this->views->watch($t),
            ]);
        }
        // a shop whose time has run out, a fight nobody watched: whoever looks in moves it on
        if ($this->games->advanceTable($game)) {
            $game->refresh();
        }
        $t = $this->games->engine($game);
        assert($t instanceof TableEngine);

        return Inertia::render('Gauntlet/Run', [
            'uuid' => $game->uuid,
            'version' => $game->version,
            'deadline' => $game->status === Game::ACTIVE && ! $t->over ? $this->deadlineOf($t) : null,
            'run' => $this->views->run($t, $seat->number),
            'table' => $this->views->table($t, $seat->number, isset($game->state['rematch'])),
            'units' => $this->runs->catalogue(),
            'traitInfo' => $this->runs->traitNames(),
            'picks' => $this->runs->picks($picks),
            'cells' => $this->cells(),
            'lastFight' => Inertia::optional(fn () => $this->lastFight($game, $seat)),
        ]);
    }

    public function join(TablePicksRequest $request, Game $game): RedirectResponse
    {
        $this->assertTable($game);
        if ($this->seats->resolve($request, $game) !== null) {
            return redirect()->route('gauntlet.tables.show', $game);
        }
        $seat = $this->games->joinTable($game, $request->validated('name') ?: ($request->user()->name ?? 'Guest'), $request->user(), $request->picks());
        if ($seat === null) {
            return back()->withErrors(['table' => 'This table is full, or has already started.']);
        }
        $this->seats->remember($game, $seat);

        return redirect()->route('gauntlet.tables.show', $game);
    }

    /** Change what you play before the start. */
    public function picks(TablePicksRequest $request, Game $game): RedirectResponse
    {
        $this->assertTable($game);
        try {
            $this->games->changeTableSeat($game, $this->seatOf($request, $game), $request->picks());
        } catch (RuleViolation $e) {
            return back()->withErrors(['table' => $e->getMessage()]);
        }

        return back();
    }

    /** Leave a table that has not started (the host may send someone away too: `seat`). */
    public function leave(Request $request, Game $game): RedirectResponse
    {
        $this->assertTable($game);
        $mine = $this->seatOf($request, $game);
        $target = $mine;
        if ($request->filled('seat') && $mine->number === 1) {
            $target = $game->seats()->where('number', (int) $request->input('seat'))->first() ?? abort(404);
        }
        try {
            $this->games->changeTableSeat($game, $target, null);
        } catch (RuleViolation $e) {
            return back()->withErrors(['table' => $e->getMessage()]);
        }

        return $target->is($mine) ? redirect()->route('gauntlet.tables.index') : back();
    }

    /** The host starts the table with whoever has joined. */
    public function start(Request $request, Game $game): RedirectResponse
    {
        $this->assertTable($game);
        abort_unless($this->seatOf($request, $game)->number === 1, 403);
        try {
            $this->games->beginTable($game);
        } catch (RuleViolation $e) {
            return back()->withErrors(['table' => $e->getMessage()]);
        }

        return redirect()->route('gauntlet.tables.show', $game);
    }

    /** After a table is over: open another with the same settings, or join the one a friend already opened. */
    public function rematch(Request $request, Game $game): RedirectResponse
    {
        $this->assertTable($game);
        $seat = $this->seatOf($request, $game);
        try {
            [$next, $mine] = $this->games->rematchTable($game, $seat, $request->user());
        } catch (RuleViolation $e) {
            return back()->withErrors(['table' => $e->getMessage()]);
        }
        if ($mine !== null) {
            $this->seats->remember($next, $mine);
        }

        return redirect()->route('gauntlet.tables.show', $next);
    }

    public function act(GauntletActionRequest $request, Game $game): RedirectResponse
    {
        $this->assertTable($game);
        try {
            $this->games->act($game, $this->seatOf($request, $game), $request->validated());
        } catch (RuleViolation $e) {
            return back()->withErrors(['action' => $e->getMessage()]);
        }

        return back();
    }

    private function assertTable(Game $game): void
    {
        abort_unless($game->game_type === Game::TYPE_TABLE, 404);
    }

    private function seatOf(Request $request, Game $game): Seat
    {
        return $this->seats->resolve($request, $game) ?? abort(403);
    }

    /** Where a person finished, once the table is over. */
    private function placeOf(Seat $seat): ?int
    {
        $state = $seat->game->state;

        return collect($state['entrants'] ?? [])->firstWhere('seat', $seat->number)['placement'] ?? null;
    }

    private function deadlineOf(TableEngine $t): ?string
    {
        return $t->deadline === null ? null : date(DATE_ATOM, $t->deadline);
    }

    /** @return ?array<string, mixed> the latest fight played for this seat (the fights of a table are logged with the seat they are for) */
    private function lastFight(Game $game, Seat $seat): ?array
    {
        return $game->events()->where('type', 'fight')->where('data->seat', $seat->number)->orderByDesc('id')->first()?->data;
    }

    /** @return list<array{key: string, q: int, r: int, terrain: string}> */
    private function cells(): array
    {
        $map = Arena::standard();

        return array_map(fn ($hex) => ['key' => $hex->key(), 'q' => $hex->q, 'r' => $hex->r, 'terrain' => $map->terrainAt($hex)->value], $map->grid->cells());
    }
}
