<?php

namespace App\Http\Controllers;

use App\Game\Board\HexMap;
use App\Game\Gauntlet\Battle\Arena;
use App\Game\Gauntlet\Battle\Battle;
use App\Game\Gauntlet\Battle\BoardSpec;
use App\Game\Gauntlet\Run\Daily;
use App\Game\Gauntlet\Run\Modifiers;
use App\Game\Gauntlet\Run\Picks;
use App\Game\Gauntlet\UnitRegistry;
use App\Models\Game;
use App\Models\GauntletResult;
use App\Services\Gauntlet\Leaderboard;
use App\Services\Gauntlet\RulesSheet;
use App\Services\Gauntlet\RunView;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

class GauntletController extends Controller
{
    /** The best finished runs: a won run beats any lost one, then rounds survived, then health left. */
    public function leaderboard(Request $request, Leaderboard $board): Response
    {
        // the day's board ranks signed-in players only: they have one try a day, a guest could try again and again
        $today = $request->query('board') === 'today';

        return Inertia::render('Gauntlet/Leaderboard', [
            'board' => $today ? 'today' : 'all',
            'today' => Daily::today(),
            'rows' => $board->rows($today),
        ]);
    }

    /** How a run works, from the same numbers the engine uses. */
    public function rules(RulesSheet $sheet): Response
    {
        return Inertia::render('Gauntlet/Rules', ['rules' => $sheet->numbers(), 'lists' => $sheet->lists()]);
    }

    /** Every unit and trait. */
    public function units(RunView $views, Picks $picks): Response
    {
        $commanders = collect($picks->all('commanders'))->map(fn (array $c) => ['id' => $c['id'], 'name' => $c['name']])->all();

        return Inertia::render('Gauntlet/Units', ['units' => array_values($views->catalogue()), 'traits' => array_values($views->traitNames()), 'commanders' => $commanders]);
    }

    public function index(Request $request, Picks $picks, RunView $views): Response
    {
        // each Commander's units, cheapest first, so the start page can show what a theme brings
        $units = collect(UnitRegistry::default()->units())->sortBy('tier')->groupBy('theme', preserveKeys: true)->map(fn ($list) => $list->keys()->values()->all())->all();

        return Inertia::render('Gauntlet/Index', ['last' => Game::playableRun($request->cookie('gauntlet_run')), 'picks' => $views->picks($picks), 'themeUnits' => $units, 'units' => $views->catalogue(), 'daily' => $this->daily($request)]);
    }

    /** @return array<string, mixed> the day's run as the start page shows it, and how the signed-in player fared in it */
    private function daily(Request $request): array
    {
        $date = Daily::today();
        $user = $request->user();
        $game = $user === null ? null : Game::dailyRunOf($user->id, $date);
        $result = $game === null ? null : GauntletResult::query()->where('game_id', $game->id)->first();
        $modifiers = Modifiers::default();
        $modifier = $modifiers->find($modifiers->idFor(Daily::seed($date)));

        return [
            'date' => $date,
            'picks' => Daily::picks($date),
            'modifier' => ['name' => $modifier['name'], 'text' => $modifier['text']],
            'players' => GauntletResult::query()->where('daily', $date)->whereNotNull('user_id')->count(),
            'played' => $game === null ? null : ['uuid' => $game->uuid, 'finished' => $result !== null, 'rounds' => $result?->rounds, 'won' => $result?->won],
        ];
    }

    /** Watch one fight between two boards written as text (see BoardSpec). Nothing is stored. */
    public function replay(Request $request): Response
    {
        $registry = UnitRegistry::default();
        $ids = array_keys($registry->units());
        $request->validate(['a' => 'nullable|string|max:300', 'b' => 'nullable|string|max:300', 'walls' => 'nullable|string|max:300']);
        $a = trim((string) $request->query('a', implode(',', array_slice($ids, 0, 4))));
        $b = trim((string) $request->query('b', implode(',', array_slice($ids, 4, 4))));
        $walls = trim((string) $request->query('walls', ''));

        $map = Arena::standard();
        $error = null;
        $result = null;
        try {
            BoardSpec::addWalls($map, $walls);
            $result = Battle::run($map, BoardSpec::board('a', $a, $registry), BoardSpec::board('b', $b, $registry), $registry);
        } catch (InvalidArgumentException $e) {
            $error = $e->getMessage();
            $map = Arena::standard();
        }

        return Inertia::render('Gauntlet/Replay', [
            // the beasts too, so a boss's headliner can be tried on the bench
            'units' => array_values(array_map(fn (array $u) => ['id' => $u['id'], 'name' => $u['name'], 'tier' => $u['tier'], 'theme' => $u['theme'], 'traits' => $u['traits']], [...$registry->units(), ...$registry->beasts()])),
            'a' => $a,
            'b' => $b,
            'wallSpec' => $walls,
            'cells' => $this->cells($map),
            'walls' => $map->walls(),
            'setup' => $result?->setup ?? [],
            'events' => $result?->events ?? [],
            'summary' => $result?->summary(),
            'error' => $error,
        ]);
    }

    /** @return list<array{key: string, q: int, r: int, terrain: string}> */
    private function cells(HexMap $map): array
    {
        return array_map(fn ($hex) => ['key' => $hex->key(), 'q' => $hex->q, 'r' => $hex->r, 'terrain' => $map->terrainAt($hex)->value], $map->grid->cells());
    }
}
