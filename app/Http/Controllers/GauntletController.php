<?php

namespace App\Http\Controllers;

use App\Game\Board\HexMap;
use App\Game\Gauntlet\Battle\Arena;
use App\Game\Gauntlet\Battle\Battle;
use App\Game\Gauntlet\Battle\BoardSpec;
use App\Game\Gauntlet\Run\Daily;
use App\Game\Gauntlet\Run\Items;
use App\Game\Gauntlet\Run\Lobby;
use App\Game\Gauntlet\Run\Modifiers;
use App\Game\Gauntlet\Run\Picks;
use App\Game\Gauntlet\Run\Relics;
use App\Game\Gauntlet\Run\Rules;
use App\Game\Gauntlet\UnitRegistry;
use App\Models\Game;
use App\Models\GauntletResult;
use App\Services\Gauntlet\RunView;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

class GauntletController extends Controller
{
    /** The best finished runs: a won run beats any lost one, then rounds survived, then health left. */
    public function leaderboard(Request $request, Picks $picks): Response
    {
        // the day's board ranks signed-in players only: they have one try a day, a guest could try again and again
        $today = $request->query('board') === 'today';
        $name = fn (string $kind, ?string $id) => $id ? ($picks->find($kind, $id)['name'] ?? null) : null;
        // wins first, a win on a harder table above one on an easier (runs from before there was a choice count as easy: it
        // was the table they had); then the rounds a run lasted, the table again, and health
        $table = "case difficulty when 'hard' then 3 when 'normal' then 2 else 1 end";
        $rows = GauntletResult::query()->when($today, fn ($q) => $q->where('daily', Daily::today())->whereNotNull('user_id'))->orderByDesc('won')->orderByRaw("case when won then {$table} else 0 end desc")
            ->orderByDesc('rounds')->orderByRaw("{$table} desc")->orderByDesc('hp')->orderBy('id')->limit(25)->get();

        return Inertia::render('Gauntlet/Leaderboard', [
            'board' => $today ? 'today' : 'all',
            'today' => Daily::today(),
            'rows' => $rows->map(fn (GauntletResult $r) => [
                'name' => $r->name, 'difficulty' => $r->difficulty ?? 'easy', 'rounds' => $r->rounds, 'won' => $r->won, 'hp' => $r->hp, 'userId' => $r->user_id,
                'commander' => $name('commanders', $r->picks['commander'] ?? null), 'coach' => $name('coaches', $r->picks['coach'] ?? null), 'sponsor' => $name('sponsors', $r->picks['sponsor'] ?? null),
            ])->all(),
        ]);
    }

    /** How a run works, from the same numbers the engine uses. */
    public function rules(Picks $picks): Response
    {
        return Inertia::render('Gauntlet/Rules', ['rules' => [
            'startHp' => Rules::START_HP, 'startGold' => Rules::START_GOLD, 'startLevel' => Rules::START_LEVEL, 'maxLevel' => Rules::MAX_LEVEL, 'rounds' => Rules::MAX_ROUNDS, 'bossEvery' => Rules::BOSS_EVERY, 'eventFrom' => Rules::EVENT_FROM, 'eventEvery' => Rules::EVENT_EVERY, 'relicChoices' => Rules::RELIC_CHOICES, 'skipGold' => Rules::RELIC_SKIP_GOLD,
            'shopSize' => Rules::SHOP_SIZE, 'bench' => Rules::BENCH_SIZE, 'rerollCost' => Rules::REROLL_COST, 'xpCost' => Rules::XP_COST, 'xpBought' => Rules::XP_BOUGHT,
            'income' => Rules::BASE_INCOME, 'interestPer' => Rules::INTEREST_PER, 'maxInterest' => Rules::MAX_INTEREST,
            'odds' => Rules::SHOP_ODDS, 'upgrades' => Rules::COMMANDER_UPGRADES,
            'players' => Lobby::RIVALS + 1, 'difficulties' => Rules::DIFFICULTIES, 'augmentRounds' => Rules::AUGMENT_ROUNDS, 'bossDrops' => Rules::BOSS_DROPS, 'knockoutDrops' => Rules::KNOCKOUT_DROPS, 'stashSize' => Rules::STASH_SIZE, 'itemSell' => Rules::ITEM_SELL,
        ], 'lists' => [
            'coaches' => array_map(fn (array $p) => ['name' => $p['name'], 'text' => $p['text']], $picks->all('coaches')),
            'sponsors' => array_map(fn (array $p) => ['name' => $p['name'], 'text' => $p['text']], $picks->all('sponsors')),
            'modifiers' => array_map(fn (array $m) => ['name' => $m['name'], 'text' => $m['text'], 'flavor' => $m['flavor'] ?? null], Modifiers::default()->all()),
            'augments' => array_values(array_map(fn (array $r) => ['name' => $r['name'], 'text' => $r['text']], array_filter(Relics::default()->relics(), fn (array $r) => $r['augment'] ?? false))),
            'items' => array_map(fn (string $slot) => ['slot' => $slot, 'list' => array_values(array_map(fn (array $i) => ['name' => $i['name'], 'text' => $i['text'], 'flavor' => $i['flavor'] ?? null], array_filter(Items::default()->all(), fn (array $i) => $i['slot'] === $slot)))], Items::SLOTS),
        ]]);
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
