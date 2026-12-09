<?php

namespace App\Http\Controllers;

use App\Game\Board\HexMap;
use App\Game\Gauntlet\Battle\Arena;
use App\Game\Gauntlet\Battle\Battle;
use App\Game\Gauntlet\Battle\BoardSpec;
use App\Game\Gauntlet\Run\Picks;
use App\Game\Gauntlet\UnitRegistry;
use App\Models\GauntletResult;
use App\Services\Gauntlet\RunView;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

class GauntletController extends Controller
{
    /** The best finished runs: a won run beats any lost one, then rounds survived, then health left. */
    public function leaderboard(Picks $picks): Response
    {
        $name = fn (string $kind, ?string $id) => $id ? ($picks->find($kind, $id)['name'] ?? null) : null;
        $rows = GauntletResult::query()->orderByDesc('won')->orderByDesc('rounds')->orderByDesc('hp')->orderBy('id')->limit(25)->get();

        return Inertia::render('Gauntlet/Leaderboard', [
            'rows' => $rows->map(fn (GauntletResult $r) => [
                'name' => $r->name, 'rounds' => $r->rounds, 'won' => $r->won, 'hp' => $r->hp, 'userId' => $r->user_id,
                'commander' => $name('commanders', $r->picks['commander'] ?? null), 'coach' => $name('coaches', $r->picks['coach'] ?? null), 'sponsor' => $name('sponsors', $r->picks['sponsor'] ?? null),
            ])->all(),
        ]);
    }

    public function index(Request $request, Picks $picks, RunView $views): Response
    {
        return Inertia::render('Gauntlet/Index', ['last' => $request->cookie('gauntlet_run'), 'picks' => $views->picks($picks)]);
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
            'units' => array_values(array_map(fn (array $u) => ['id' => $u['id'], 'name' => $u['name'], 'tier' => $u['tier'], 'theme' => $u['theme'], 'traits' => $u['traits']], $registry->units())),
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
