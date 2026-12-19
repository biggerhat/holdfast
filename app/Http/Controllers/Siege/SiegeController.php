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
use App\Services\Siege\SiegeBoards;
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

    public function index(Request $request, SiegeBoards $boards): Response
    {
        $rules = SiegeRules::default();
        $user = $request->user();

        return Inertia::render('Siege/Index', [
            'champions' => $this->views->champions(),
            'catalogue' => array_map(fn (array $s) => ['name' => $s['name'], 'text' => $s['text'], 'levels' => $s['levels']], $rules->d['structures']),
            'rules' => ['waves' => $rules->waves(), 'lives' => (int) $rules->d['lives'], 'gold' => (int) $rules->d['gold'], 'wave_bonus' => (int) $rules->d['wave_bonus']],
            'mine' => $user === null ? [] : $boards->mine($user),
            'best' => $boards->best('standard'),
            'best_endless' => $boards->best('endless'),
            'daily' => $boards->daily($user),
            'weekly' => $boards->weekly($user),
        ]);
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

    /** Open a co-op siege: the others join from the link on the page, and the host begins it when they are in. */
    public function startCoop(Request $request): RedirectResponse
    {
        $chosen = $request->validate(['champion' => ['required', Rule::in(SiegeRules::default()->championIds())]]);
        [$game, $seat] = $this->games->startSiege($request->user()->name ?? 'Host', $request->user(), $chosen['champion'], coop: true);
        $this->seats->remember($game, $seat);

        return redirect()->route('siege.show', $game);
    }

    /** Open The Lapse: a co-op siege of three to eight in which some defenders are secretly plants. */
    public function startLapse(Request $request): RedirectResponse
    {
        $chosen = $request->validate(['champion' => ['required', Rule::in(SiegeRules::default()->championIds())]]);
        [$game, $seat] = $this->games->startSiege($request->user()->name ?? 'Host', $request->user(), $chosen['champion'], lapse: true);
        $this->seats->remember($game, $seat);

        return redirect()->route('siege.show', $game);
    }

    /** The page a defender lands on from the invite link. */
    public function joinForm(Request $request, Game $game): Response|RedirectResponse
    {
        abort_unless($game->game_type === Game::TYPE_SIEGE && in_array($game->mode, ['coop', 'lapse'], true), 404);
        if ($this->seats->resolve($request, $game) !== null) {
            return redirect()->route('siege.show', $game);
        }
        $host = $game->seats()->where('number', 1)->first();

        return Inertia::render('Siege/Join', [
            'uuid' => $game->uuid, 'host' => $host->name ?? 'Someone', 'lapse' => $game->mode === 'lapse',
            'open' => $game->status === Game::ACTIVE && $game->seats()->count() < $game->max_players && (($game->state['open'] ?? false) || $game->seats()->count() < 2),
            'wave' => (int) ($game->state['wave'] ?? 0),
            'name' => $request->user()->name ?? '',
            'champions' => array_map(fn (array $c) => ['id' => $c['id'], 'name' => $c['name'], 'text' => $c['text']], $this->views->champions()),
            'taken' => (string) $game->seats()->where('number', 1)->value('champion'),
        ]);
    }

    public function join(Request $request, Game $game): RedirectResponse
    {
        $data = $request->validate(['name' => [Rule::requiredIf($request->user() === null), 'nullable', 'string', 'max:30'], 'champion' => ['required', Rule::in(SiegeRules::default()->championIds())]]);
        abort_unless($game->game_type === Game::TYPE_SIEGE && in_array($game->mode, ['coop', 'lapse'], true), 404);
        $seat = $this->games->joinSiege($game, $request->user()->name ?? (string) $data['name'], $request->user(), $data['champion']);
        if ($seat === null) {
            return back()->withErrors(['name' => 'That siege is full, or has already begun.']);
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
        // the engine is read from the saved game only when a prop that needs it is asked for: a poll that wants the version alone never loads it
        $loaded = null;
        $engine = function () use ($game, &$loaded): SiegeEngine {
            $loaded ??= $this->games->engine($game);
            assert($loaded instanceof SiegeEngine);

            return $loaded;
        };

        return Inertia::render('Siege/Play', [
            // the version alone: what a poll asks for, to know whether anything changed before it fetches the rest
            'sync' => fn () => ['version' => $game->version],
            'siege' => fn () => $this->views->for($game, $engine(), $seat->number, withReplay: false),
            // the last wave's replay is the biggest part of the page and changes only when a wave is fought: reloads leave it out until asked
            'last' => fn () => $this->views->replay($engine(), $seat->number),
            // the map is sent once, not with every action: but a co-op board grows when the host begins, so its key follows the radius
            'board' => Inertia::once(fn () => $this->views->board($engine()))->as('siege-board-'.(int) ($game->state['radius'] ?? 0)),
            // and the structure list never changes during a siege
            'catalogue' => Inertia::once(fn () => $this->views->catalogue($engine())),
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
        try {
            $this->games->act($game, $request->seat(), $request->validated());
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
