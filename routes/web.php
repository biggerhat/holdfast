<?php

use App\Http\Controllers\Admin\AuditController as AdminAuditController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\GamesController as AdminGamesController;
use App\Http\Controllers\Admin\LogsController as AdminLogsController;
use App\Http\Controllers\Admin\SystemController as AdminSystemController;
use App\Http\Controllers\Admin\UsersController as AdminUsersController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Expedition\ExpeditionController;
use App\Http\Controllers\Games\GameActionController;
use App\Http\Controllers\Games\GameController;
use App\Http\Controllers\Games\PuzzleController;
use App\Http\Controllers\Gauntlet\RunController as GauntletRunController;
use App\Http\Controllers\Gauntlet\TableController as GauntletTableController;
use App\Http\Controllers\GauntletController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\LiveController;
use App\Http\Controllers\PlayerController;
use App\Http\Controllers\ReferenceController;
use App\Http\Controllers\Siege\SiegeController;
use App\Http\Controllers\Skirmish\SkirmishController;
use App\Http\Controllers\StatsController;
use Illuminate\Support\Facades\Route;

Route::get('/', [ReferenceController::class, 'home'])->name('home');
Route::get('/holdfast', [ReferenceController::class, 'holdfast'])->name('holdfast.index');

// Public reference pages
Route::get('/rules', [ReferenceController::class, 'rules'])->name('rules');
Route::get('/characters', [ReferenceController::class, 'characters'])->name('characters');
Route::get('/characters/{champion}', [ReferenceController::class, 'character'])->name('characters.show')->where('champion', '[a-z-]+');
Route::get('/play', [ReferenceController::class, 'play'])->name('play');
Route::get('/cards', [ReferenceController::class, 'cards'])->name('cards')->middleware('throttle:60,1,pages');
Route::get('/players/{user}', [PlayerController::class, 'show'])->whereNumber('user')->name('players.show')->middleware('throttle:60,1,pages');
Route::get('/health', HealthController::class)->name('health');
Route::get('/stats', StatsController::class)->name('stats')->middleware('throttle:60,1,pages');
Route::get('/gauntlet', [GauntletController::class, 'index'])->name('gauntlet.index');
Route::get('/gauntlet/rules', [GauntletController::class, 'rules'])->name('gauntlet.rules');
Route::get('/gauntlet/units', [GauntletController::class, 'units'])->name('gauntlet.units');
Route::get('/gauntlet/leaderboard', [GauntletController::class, 'leaderboard'])->name('gauntlet.leaderboard')->middleware('throttle:60,1,pages');
Route::get('/gauntlet/replay', [GauntletController::class, 'replay'])->name('gauntlet.replay')->middleware('throttle:30,1,replay');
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
Route::get('/archive', [ReferenceController::class, 'archive'])->name('archive')->middleware('throttle:60,1,pages');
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

// the real-time game spike: not linked from the site
Route::get('/live', [LiveController::class, 'show'])->name('live.show');
Route::get('/delve', [LiveController::class, 'delve'])->name('delve.show');
Route::post('/live/join', [LiveController::class, 'join'])->name('live.join')->middleware('throttle:30,1,live-join');
Route::get('/siege', [SiegeController::class, 'index'])->name('siege.index');
Route::post('/siege', [SiegeController::class, 'start'])->name('siege.start')->middleware('throttle:20,1,siege-start');
Route::post('/siege/daily', [SiegeController::class, 'startDaily'])->name('siege.daily')->middleware('throttle:20,1,siege-start');
Route::get('/siege/{game:uuid}', [SiegeController::class, 'show'])->name('siege.show');
Route::post('/siege/weekly', [SiegeController::class, 'startWeekly'])->name('siege.weekly')->middleware('throttle:20,1,siege-start');
Route::post('/siege/coop', [SiegeController::class, 'startCoop'])->name('siege.coop')->middleware('throttle:20,1,siege-start');
Route::post('/siege/lapse', [SiegeController::class, 'startLapse'])->name('siege.lapse')->middleware('throttle:20,1,siege-start');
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
    Route::put('/ready', [GameController::class, 'ready'])->name('ready')->middleware('throttle:60,1,games-ready');
    Route::post('/bots', [GameController::class, 'addBot'])->name('bots.store')->middleware('throttle:30,1,games-bots');
    Route::delete('/bots/{number}', [GameController::class, 'removeBot'])->whereNumber('number')->name('bots.destroy')->middleware('throttle:30,1,games-bots');
    Route::post('/bots/step', [GameController::class, 'stepBot'])->name('bots.step')->middleware('throttle:900,1,games-bot-step');
    Route::post('/deploy', [GameController::class, 'deploy'])->name('deploy')->middleware('throttle:60,1,games-deploy');
    Route::post('/draft', [GameController::class, 'draft'])->name('draft')->middleware('throttle:60,1,games-draft');
    Route::post('/start', [GameController::class, 'start'])->name('start')->middleware('throttle:20,1,games-start');
    Route::post('/actions', [GameActionController::class, 'store'])->name('actions')->middleware('throttle:240,1,games-actions');
    Route::post('/quit', [GameActionController::class, 'quit'])->name('quit')->middleware('throttle:30,1,games-quit');
});

Route::get('dashboard', DashboardController::class)->middleware(['auth', 'verified'])->name('dashboard');

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';

// The admin section: monitoring, games, accounts, the audit trail. Anyone who is not an administrator gets "not found".
Route::middleware(['auth', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', AdminDashboardController::class)->name('index');
    Route::get('/games', [AdminGamesController::class, 'index'])->name('games');
    Route::get('/games/{game}', [AdminGamesController::class, 'show'])->name('games.show');
    Route::post('/games/{game}/finish', [AdminGamesController::class, 'finish'])->name('games.finish');
    Route::delete('/games/{game}', [AdminGamesController::class, 'destroy'])->name('games.destroy');
    Route::get('/users', [AdminUsersController::class, 'index'])->name('users');
    Route::get('/users/{user}', [AdminUsersController::class, 'show'])->whereNumber('user')->name('users.show');
    Route::post('/users/{user}/suspend', [AdminUsersController::class, 'suspend'])->whereNumber('user')->name('users.suspend');
    Route::post('/users/{user}/restore', [AdminUsersController::class, 'restore'])->whereNumber('user')->name('users.restore');
    Route::post('/users/{user}/admin', [AdminUsersController::class, 'admin'])->whereNumber('user')->name('users.admin');
    Route::get('/system', [AdminSystemController::class, 'index'])->name('system');
    Route::post('/system/announcement', [AdminSystemController::class, 'announce'])->name('system.announce');
    Route::post('/system/jobs/retry-all', [AdminSystemController::class, 'retryAll'])->name('system.retry-all');
    Route::post('/system/jobs/{uuid}/retry', [AdminSystemController::class, 'retry'])->name('system.retry');
    Route::delete('/system/jobs/{uuid}', [AdminSystemController::class, 'forget'])->name('system.forget');
    Route::get('/logs', AdminLogsController::class)->name('logs');
    Route::get('/audit', AdminAuditController::class)->name('audit');
});
