<?php

use App\Game\Cards\CardRegistry;
use App\Http\Controllers\Expedition\ExpeditionController;
use App\Http\Controllers\Games\GameActionController;
use App\Http\Controllers\Games\GameController;
use App\Http\Controllers\Games\PuzzleController;
use App\Http\Controllers\Gauntlet\RunController as GauntletRunController;
use App\Http\Controllers\Gauntlet\TableController as GauntletTableController;
use App\Http\Controllers\GauntletController;
use App\Http\Controllers\PlayerController;
use App\Http\Controllers\ReferenceController;
use App\Http\Controllers\Siege\SiegeController;
use App\Http\Controllers\Skirmish\SkirmishController;
use App\Http\Controllers\StatsController;
use App\Models\Game;
use App\Models\GauntletResult;
use App\Models\Seat;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', [ReferenceController::class, 'home'])->name('home');
Route::get('/holdfast', [ReferenceController::class, 'holdfast'])->name('holdfast.index');

// Public reference pages
Route::get('/rules', [ReferenceController::class, 'rules'])->name('rules');
Route::get('/characters', [ReferenceController::class, 'characters'])->name('characters');
Route::get('/characters/{champion}', [ReferenceController::class, 'character'])->name('characters.show')->where('champion', '[a-z-]+');
Route::get('/play', [ReferenceController::class, 'play'])->name('play');
Route::get('/cards', [ReferenceController::class, 'cards'])->name('cards');
Route::get('/players/{user}', [PlayerController::class, 'show'])->whereNumber('user')->name('players.show');
Route::get('/health', function () {
    $tick = Cache::get('holdfast.async_tick_at');
    $slow = Game::query()->where('status', Game::ACTIVE)->where('turn_hours', '>', 0)->count();
    $overdue = Game::query()->where('status', Game::ACTIVE)->where('turn_hours', '>', 0)->where('turn_deadline', '<', now()->subMinutes(15))->count();
    $age = $tick === null ? null : now()->timestamp - $tick;
    // the scheduler matters only while slow games exist: it is what plays on for anyone who ran out of time
    $ok = $slow === 0 || ($age !== null && $age < 900 && $overdue === 0);

    return response()->json(['ok' => $ok, 'slow_games' => $slow, 'overdue' => $overdue, 'scheduler_seconds_ago' => $age], $ok ? 200 : 503);
})->name('health');
Route::get('/stats', StatsController::class)->name('stats');
Route::get('/gauntlet', [GauntletController::class, 'index'])->name('gauntlet.index');
Route::get('/gauntlet/rules', [GauntletController::class, 'rules'])->name('gauntlet.rules');
Route::get('/gauntlet/units', [GauntletController::class, 'units'])->name('gauntlet.units');
Route::get('/gauntlet/leaderboard', [GauntletController::class, 'leaderboard'])->name('gauntlet.leaderboard');
Route::get('/gauntlet/replay', [GauntletController::class, 'replay'])->name('gauntlet.replay');
Route::post('/gauntlet/runs', [GauntletRunController::class, 'start'])->name('gauntlet.runs.start')->middleware('throttle:20,1,gauntlet-start');
Route::post('/gauntlet/daily', [GauntletRunController::class, 'daily'])->name('gauntlet.daily')->middleware('throttle:20,1,gauntlet-start');
// finished runs as data, for balance questions after the fact (read only; nothing about who played)
Route::get('/gauntlet/runs/recent', [GauntletRunController::class, 'recent'])->name('gauntlet.runs.recent')->middleware('throttle:60,1');
Route::get('/gauntlet/runs/{game:uuid}/report', [GauntletRunController::class, 'report'])->name('gauntlet.runs.report')->middleware('throttle:60,1');
Route::prefix('/gauntlet/runs/{game:uuid}')->name('gauntlet.runs.')->group(function () {
    Route::get('/', [GauntletRunController::class, 'show'])->name('show');
    Route::post('/actions', [GauntletRunController::class, 'act'])->name('actions')->middleware('throttle:240,1,gauntlet-actions');
});
Route::get('/gauntlet/tables', [GauntletTableController::class, 'index'])->name('gauntlet.tables.index');
Route::post('/gauntlet/tables', [GauntletTableController::class, 'store'])->name('gauntlet.tables.store')->middleware('throttle:20,1,gauntlet-tables');
Route::prefix('/gauntlet/tables/{game:uuid}')->name('gauntlet.tables.')->group(function () {
    Route::get('/', [GauntletTableController::class, 'show'])->name('show');
    Route::post('/rematch', [GauntletTableController::class, 'rematch'])->name('rematch')->middleware('throttle:20,1,gauntlet-tables');
    Route::post('/join', [GauntletTableController::class, 'join'])->name('join')->middleware('throttle:30,1,gauntlet-tables-join');
    Route::patch('/picks', [GauntletTableController::class, 'picks'])->name('picks');
    Route::post('/leave', [GauntletTableController::class, 'leave'])->name('leave');
    Route::post('/start', [GauntletTableController::class, 'start'])->name('start');
    Route::post('/actions', [GauntletTableController::class, 'act'])->name('actions')->middleware('throttle:240,1,gauntlet-actions');
});
Route::get('/updates', [ReferenceController::class, 'updates'])->name('updates');
Route::get('/lore', [ReferenceController::class, 'lore'])->name('lore');
Route::get('/archive', [ReferenceController::class, 'archive'])->name('archive');
Route::get('/credits', [ReferenceController::class, 'credits'])->name('credits');
Route::get('/cards/{card}/print', [ReferenceController::class, 'printCard'])->name('cards.print');

// Each throttle has its own bucket name: unnamed throttles share one counter per client across every route that uses them.
// Games are playable by guests: a seat is held by a secret in a cookie (or the rejoin link), an account is optional.
Route::get('/skirmish', [SkirmishController::class, 'index'])->name('skirmish.index');
Route::post('/skirmish', [SkirmishController::class, 'start'])->name('skirmish.start')->middleware('throttle:20,1,skirmish-start');
Route::get('/skirmish/{game:uuid}', [SkirmishController::class, 'show'])->name('skirmish.show');
Route::post('/skirmish/{game:uuid}/join', [SkirmishController::class, 'join'])->name('skirmish.join')->middleware('throttle:30,1,skirmish-join');
Route::post('/skirmish/{game:uuid}/actions', [SkirmishController::class, 'act'])->name('skirmish.actions')->middleware('throttle:240,1,skirmish-actions');
Route::get('/expedition', [ExpeditionController::class, 'index'])->name('expedition.index');
Route::post('/expedition', [ExpeditionController::class, 'start'])->name('expedition.start')->middleware('throttle:20,1,expedition-start');
Route::get('/expedition/{game:uuid}', [ExpeditionController::class, 'show'])->name('expedition.show');
Route::post('/expedition/{game:uuid}/actions', [ExpeditionController::class, 'act'])->name('expedition.actions')->middleware('throttle:300,1,expedition-actions');

Route::get('/holdfast/puzzles', [PuzzleController::class, 'index'])->name('puzzles.index');
Route::post('/holdfast/puzzles/{puzzle}', [PuzzleController::class, 'start'])->name('puzzles.start')->middleware('throttle:30,1,puzzles-start');

Route::get('/siege', [SiegeController::class, 'index'])->name('siege.index');
Route::post('/siege', [SiegeController::class, 'start'])->name('siege.start')->middleware('throttle:20,1,siege-start');
Route::post('/siege/daily', [SiegeController::class, 'startDaily'])->name('siege.daily')->middleware('throttle:20,1,siege-start');
Route::get('/siege/{game:uuid}', [SiegeController::class, 'show'])->name('siege.show');
Route::post('/siege/weekly', [SiegeController::class, 'startWeekly'])->name('siege.weekly')->middleware('throttle:20,1,siege-start');
Route::post('/siege/coop', [SiegeController::class, 'startCoop'])->name('siege.coop')->middleware('throttle:20,1,siege-start');
Route::get('/siege/{game:uuid}/join', [SiegeController::class, 'joinForm'])->name('siege.join');
Route::post('/siege/{game:uuid}/join', [SiegeController::class, 'join'])->name('siege.join.store')->middleware('throttle:30,1,siege-join');
Route::get('/siege/{game:uuid}/result', [SiegeController::class, 'result'])->name('siege.result');
Route::post('/siege/{game:uuid}/actions', [SiegeController::class, 'act'])->name('siege.actions')->middleware('throttle:240,1,siege-actions');
Route::post('/games/practice', [GameController::class, 'practice'])->name('games.practice')->middleware('throttle:20,1,games-practice');
Route::get('/games/new', [GameController::class, 'create'])->name('games.create');
Route::post('/games', [GameController::class, 'store'])->name('games.store')->middleware('throttle:20,1,games-create');
Route::prefix('/games/{game:uuid}')->name('games.')->group(function () {
    Route::get('/', [GameController::class, 'show'])->name('show');
    Route::get('/log', [GameController::class, 'log'])->name('log');
    Route::get('/join', [GameController::class, 'joinForm'])->name('join');
    Route::get('/watch', [GameController::class, 'watch'])->name('watch');
    Route::post('/join', [GameController::class, 'join'])->name('join.store')->middleware('throttle:30,1,games-join');
    Route::get('/seats/{token}', [GameController::class, 'rejoin'])->name('rejoin')->middleware('throttle:30,1,games-rejoin');
    Route::get('/result', [GameController::class, 'result'])->name('result');
    Route::post('/claim', [GameController::class, 'claim'])->name('claim')->middleware(['auth', 'throttle:30,1,games-claim']);
    Route::put('/loadout', [GameController::class, 'loadout'])->name('loadout')->middleware('throttle:60,1,games-loadout');
    Route::post('/bots', [GameController::class, 'addBot'])->name('bots.store')->middleware('throttle:30,1,games-bots');
    Route::delete('/bots/{number}', [GameController::class, 'removeBot'])->whereNumber('number')->name('bots.destroy')->middleware('throttle:30,1,games-bots');
    Route::post('/bots/step', [GameController::class, 'stepBot'])->name('bots.step')->middleware('throttle:900,1,games-bot-step');
    Route::post('/deploy', [GameController::class, 'deploy'])->name('deploy')->middleware('throttle:60,1,games-deploy');
    Route::post('/draft', [GameController::class, 'draft'])->name('draft')->middleware('throttle:60,1,games-draft');
    Route::post('/start', [GameController::class, 'start'])->name('start')->middleware('throttle:20,1,games-start');
    Route::post('/actions', [GameActionController::class, 'store'])->name('actions')->middleware('throttle:240,1,games-actions');
    Route::post('/quit', [GameActionController::class, 'quit'])->name('quit')->middleware('throttle:30,1,games-quit');
});

Route::get('dashboard', function (Request $request) {
    // puzzles have their own page (with what you have solved): they would bury the real matches here
    $matches = Seat::query()->where('user_id', $request->user()->id)->whereHas('game', fn ($q) => $q->where('game_type', Game::TYPE_HOLDFAST)->whereNull('puzzle'))->with('game')->latest('id')->limit(30)->get()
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
    Seat::query()->where('user_id', $request->user()->id)->whereHas('game', fn ($q) => $q->where('game_type', Game::TYPE_HOLDFAST))->with('game')->get()
        ->filter(fn (Seat $s) => $s->game->status === Game::FINISHED && ! $s->game->practice)
        ->each(function (Seat $s) use (&$record) {
            $record[$s->champion] ??= ['champion' => $s->champion, 'games' => 0, 'wins' => 0];
            $record[$s->champion]['games']++;
            $record[$s->champion]['wins'] += $s->game->seatWon($s->number) ? 1 : 0;
        });
    usort($record, fn ($a, $b) => $b['games'] <=> $a['games']);
    $u = $request->user();

    // the other games: Skirmish, Expedition and Siege, newest first
    $routes = [Game::TYPE_SKIRMISH => 'skirmish.show', Game::TYPE_EXPEDITION => 'expedition.show', Game::TYPE_SIEGE => 'siege.show', Game::TYPE_TABLE => 'gauntlet.tables.show'];
    $others = Seat::query()->where('user_id', $request->user()->id)->whereHas('game', fn ($q) => $q->whereIn('game_type', array_keys($routes)))->with('game')->latest('id')->limit(12)->get()
        ->map(fn (Seat $s) => [
            'type' => $s->game->game_type,
            'href' => route($routes[$s->game->game_type], $s->game),
            'status' => $s->game->status,
            'result' => $s->game->status === Game::FINISHED ? ($s->game->winner_seat === $s->number ? 'won' : ($s->game->winner_seat === null && $s->game->game_type === Game::TYPE_SKIRMISH ? 'draw' : 'lost')) : null,
            'score' => $s->game->game_type === Game::TYPE_SIEGE ? $s->game->score : null,
            // a Gauntlet table: where you finished of the eight
            'place' => $s->game->game_type === Game::TYPE_TABLE && $s->game->status === Game::FINISHED ? collect($s->game->state['entrants'] ?? [])->firstWhere('seat', $s->number)['placement'] ?? null : null,
            'champion' => $s->game->game_type === Game::TYPE_SKIRMISH ? null : $s->champion,
            'when' => $s->game->updated_at?->diffForHumans(),
        ])->all();

    return Inertia::render('Dashboard', ['others' => $others, 'matches' => $matches, 'record' => array_values($record), 'names' => collect(CardRegistry::default()->componentSummaries('champions'))->pluck('name', 'id'), 'rating' => ['value' => $u->rating, 'games' => $u->rated_games, 'wins' => $u->rated_wins], 'gauntlet' => GauntletResult::summary($u->id, 5, true)]);
})->middleware(['auth', 'verified'])->name('dashboard');

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
