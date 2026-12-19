<?php

namespace App\Http\Controllers\Games;

use App\Game\Cards\CardRegistry;
use App\Game\Engine\RuleViolation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Games\JoinGameRequest;
use App\Http\Requests\Games\LoadoutRequest;
use App\Http\Requests\Games\StoreGameRequest;
use App\Models\Game;
use App\Services\Game\GameService;
use App\Services\Game\GameView;
use App\Services\Game\SeatResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\OnceProp;
use Inertia\Response;

class GameController extends Controller
{
    public function __construct(
        private readonly GameService $games,
        private readonly SeatResolver $seats,
        private readonly GameView $views,
        private readonly CardRegistry $registry,
    ) {}

    public function create(): Response
    {
        return Inertia::render('Games/Create');
    }

    public function store(StoreGameRequest $request): RedirectResponse
    {
        [$game, $seat] = $this->games->create(
            hostName: $request->user()->name ?? (string) $request->validated('name'),
            maxPlayers: (int) $request->validated('max_players'),
            user: $request->user(),
            map: $request->validated('map') ?? 'classic',
            mode: $request->validated('mode') ?? 'standard',
            deployChoice: (bool) $request->validated('deploy_choice'),
            turnHours: (int) ($request->validated('turn_hours') ?? 0),
            teams: (bool) $request->validated('team_mode'),
        );
        $this->seats->remember($game, $seat);

        return redirect()->route('games.show', $game);
    }

    public function practice(Request $request): RedirectResponse
    {
        [$game, $seat] = $this->games->practice($request->user()?->name ?? 'You', $request->user());
        $this->seats->remember($game, $seat);

        return redirect()->route('games.show', $game);
    }

    public function log(Request $request, Game $game): Response|RedirectResponse
    {
        $seat = $this->seats->resolve($request, $game);
        if ($seat === null) {
            return redirect()->route('games.join', $game);
        }

        return Inertia::render('Games/Log', [
            'uuid' => $game->uuid,
            'status' => $game->status,
            'winner_seat' => $game->winner_seat,
            'seats' => $game->seats()->get()->map(fn ($s) => ['number' => $s->number, 'name' => $s->name, 'champion' => $s->champion])->all(),
            'cards' => array_map(fn ($c) => ['name' => $c->name], $this->registry->cards()),
            'log' => $game->events()->orderBy('id')->get()->map(fn ($e) => ['type' => $e->type, 'data' => $e->data])->all(),
        ]);
    }

    /** A finished match's result and full log, readable by anyone with the link. */
    public function result(Game $game): Response
    {
        abort_unless($game->status === Game::FINISHED, 404);

        return Inertia::render('Games/Log', [
            'uuid' => $game->uuid,
            'status' => $game->status,
            'winner_seat' => $game->winner_seat,
            'public' => true,
            'team_mode' => (bool) $game->team_mode,
            'seats' => $game->seats()->get()->map(fn ($s) => [
                'number' => $s->number, 'name' => $s->name, 'champion' => $s->champion,
                'champion_name' => $this->registry->componentName('champions', $s->champion), 'coach_name' => $this->registry->componentName('coaches', $s->coach), 'sponsor_name' => $this->registry->componentName('sponsors', $s->sponsor),
            ])->all(),
            'cards' => array_map(fn ($c) => ['name' => $c->name], $this->registry->cards()),
            'log' => $game->events()->orderBy('id')->get()->map(fn ($e) => ['type' => $e->type, 'data' => $e->data])->all(),
        ]);
    }

    /** Every card, once per page load: the cards never change during a match, so updates do not resend them. */
    private function cardList(): OnceProp
    {
        return Inertia::once(fn () => array_map(fn ($c) => $c->toArray(), $this->registry->cards()));
    }

    public function show(Request $request, Game $game): Response|RedirectResponse
    {
        $seat = $this->seats->resolve($request, $game);
        if ($seat === null) {
            return redirect()->route('games.join', $game);
        }
        $this->seats->remember($game, $seat); // a signed-in user on a new browser gets the cookie back

        return Inertia::render('Games/Show', [
            'game' => $this->views->for($game, $seat),
            'cards' => $this->cardList(),
            'catalogue' => [
                'champions' => $this->registry->componentSummaries('champions'),
                'coaches' => $this->registry->componentSummaries('coaches'),
                'sponsors' => $this->registry->componentSummaries('sponsors'),
            ],
            // what the draft board shows when someone previews a pack: everything the Characters page does
            'preview' => $game->status === Game::DRAFTING ? [
                'champions' => $this->registry->componentDetails('champions'),
                'coaches' => $this->registry->componentDetails('coaches'),
                'sponsors' => $this->registry->componentDetails('sponsors'),
            ] : null,
            'links' => [
                'invite' => route('games.join', $game),
                // the rejoin link is a password for this seat: shown only to the seat that holds it
                'rejoin' => route('games.rejoin', [$game, $seat->token]),
                'watch' => route('games.watch', $game),
            ],
        ]);
    }

    /** Anyone with the link may watch a match that has begun: the table as an outsider sees it, with no hands and no controls. */
    public function watch(Request $request, Game $game): Response|RedirectResponse
    {
        if ($this->seats->resolve($request, $game) !== null) {
            return redirect()->route('games.show', $game);
        }
        if (! in_array($game->status, [Game::ACTIVE, Game::FINISHED], true)) {
            return redirect()->route('games.join', $game);
        }

        return Inertia::render('Games/Show', [
            'game' => $this->views->for($game, null),
            'cards' => $this->cardList(),
            'catalogue' => ['champions' => [], 'coaches' => [], 'sponsors' => []],
            'preview' => null,
            'links' => ['invite' => route('games.join', $game), 'rejoin' => null, 'watch' => route('games.watch', $game)],
        ]);
    }

    public function joinForm(Request $request, Game $game): Response|RedirectResponse
    {
        if ($this->seats->resolve($request, $game)) {
            return redirect()->route('games.show', $game);
        }

        return Inertia::render('Games/Join', [
            'uuid' => $game->uuid,
            'status' => $game->status,
            'full' => $game->seats()->count() >= $game->max_players,
            'players' => $game->seats()->pluck('name'),
        ]);
    }

    public function join(JoinGameRequest $request, Game $game): RedirectResponse
    {
        if ($seat = $this->seats->resolve($request, $game)) {
            return redirect()->route('games.show', $game);
        }
        $seat = $this->games->join($game, $request->user()->name ?? (string) $request->validated('name'), $request->user());
        if ($seat === null) {
            return back()->withErrors(['name' => 'This game is full or has already started.']);
        }
        $this->seats->remember($game, $seat);

        return redirect()->route('games.show', $game);
    }

    /** Come back to a seat from any browser, using the secret link. */
    public function rejoin(Game $game, string $token): RedirectResponse
    {
        $seat = $game->seats()->where('token', $token)->first();
        abort_if($seat === null, 404);
        $this->seats->remember($game, $seat);

        return redirect()->route('games.show', $game);
    }

    /** A signed-in player adds a finished match they played as a guest to their history. */
    public function claim(Request $request, Game $game): RedirectResponse
    {
        $seat = $this->seats->resolve($request, $game);
        $user = $request->user();
        if ($game->status !== Game::FINISHED || $seat === null || $seat->user_id !== null || $user === null || $game->seats()->where('user_id', $user->id)->exists()) {
            return back()->withErrors(['action' => 'This match cannot be added to your history.']);
        }
        $seat->update(['user_id' => $user->id]);

        return back();
    }

    public function loadout(LoadoutRequest $request, Game $game): RedirectResponse
    {
        $seat = $this->seats->resolve($request, $game);
        abort_if($seat === null, 403);
        if ($request->filled('seat') && (int) $request->validated('seat') !== $seat->number) {
            abort_unless($seat->isHost(), 403);
            try {
                $this->games->setBot($game, (int) $request->validated('seat'), $request->validated('champion'), $request->validated('coach'), $request->validated('sponsor'), $request->validated('style'), $request->validated('level'));
            } catch (RuleViolation $e) {
                return back()->withErrors(['loadout' => $e->getMessage()]);
            }

            return back();
        }
        try {
            $this->games->setLoadout($seat, $request->validated('champion'), $request->validated('coach'), $request->validated('sponsor'));
        } catch (RuleViolation $e) {
            return back()->withErrors(['loadout' => $e->getMessage()]);
        }

        return back();
    }

    /** A guest says they are ready (or take it back) while the host waits in the lobby. */
    public function ready(Request $request, Game $game): RedirectResponse
    {
        $seat = $this->seats->resolve($request, $game);
        abort_if($seat === null, 403);
        try {
            $this->games->setReady($seat, $request->boolean('ready'));
        } catch (RuleViolation $e) {
            return back()->withErrors(['ready' => $e->getMessage()]);
        }

        return back();
    }

    public function addBot(Request $request, Game $game): RedirectResponse
    {
        $seat = $this->seats->resolve($request, $game);
        abort_if($seat === null || ! $seat->isHost(), 403);
        try {
            $this->games->addBot($game, $request->input('style'), $request->input('level'));
        } catch (RuleViolation $e) {
            return back()->withErrors(['bots' => $e->getMessage()]);
        }

        return back();
    }

    public function removeBot(Request $request, Game $game, int $number): RedirectResponse
    {
        $seat = $this->seats->resolve($request, $game);
        abort_if($seat === null || ! $seat->isHost(), 403);
        try {
            $this->games->removeBot($game, $number);
        } catch (RuleViolation $e) {
            return back()->withErrors(['bots' => $e->getMessage()]);
        }

        return back();
    }

    /** A browser nudging a bot to make its next move. Harmless if it is too early or no bot is up. */
    public function stepBot(Request $request, Game $game): RedirectResponse
    {
        abort_if($this->seats->resolve($request, $game) === null, 403);
        $this->games->stepBot($game);

        return back();
    }

    public function deploy(Request $request, Game $game): RedirectResponse
    {
        $seat = $this->seats->resolve($request, $game);
        abort_if($seat === null, 403);
        $request->validate(['hex' => ['required', 'string', 'max:16']]);
        try {
            $this->games->deployPick($seat, $request->input('hex'));
        } catch (RuleViolation $e) {
            return back()->withErrors(['deploy' => $e->getMessage()]);
        }

        return back();
    }

    public function draft(Request $request, Game $game): RedirectResponse
    {
        $seat = $this->seats->resolve($request, $game);
        abort_if($seat === null, 403);
        $request->validate(['pick' => ['required', 'string', 'max:64']]);
        try {
            $this->games->draftPick($seat, $request->input('pick'));
        } catch (RuleViolation $e) {
            return back()->withErrors(['draft' => $e->getMessage()]);
        }

        return back();
    }

    public function start(Request $request, Game $game): RedirectResponse
    {
        $seat = $this->seats->resolve($request, $game);
        abort_if($seat === null || ! $seat->isHost(), 403);
        $waiting = $this->games->notReady($game);
        if ($waiting !== []) {
            return back()->withErrors(['start' => 'Waiting for '.implode(', ', $waiting).' to be ready.']);
        }
        try {
            $this->games->start($game);
        } catch (RuleViolation $e) {
            return back()->withErrors(['start' => $e->getMessage()]);
        }

        return back();
    }
}
