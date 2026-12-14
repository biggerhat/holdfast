<?php

namespace App\Http\Controllers;

use App\Game\Cards\CardRegistry;
use App\Game\Gauntlet\Run\Picks;
use App\Game\Gauntlet\UnitRegistry;
use App\Game\Rules\RuleSet;
use App\Game\Skirmish\SkirmishRules;
use App\Models\Game;
use App\Services\Lore\Archive;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Public pages that explain the game: no seat or account needed. */
class ReferenceController extends Controller
{
    public function __construct(private readonly CardRegistry $registry) {}

    /** The front door: the world of Moor, its cast, the games set there and what changed lately. */
    public function home(Request $request): Response
    {
        $lore = $this->loreData();

        return Inertia::render('Welcome', [
            'champions' => $this->cast(),
            'lore' => [
                'intro' => $lore['intro'],
                'sections' => collect($lore['sections'])->map(fn (array $s) => ['id' => $s['id'], 'title' => $s['title'], 'lead' => $s['paragraphs'][0] ?? (isset($s['entries'][0]) ? "{$s['entries'][0]['name']}: {$s['entries'][0]['text']}" : null)])->values(),
            ],
            'news' => array_map(fn (array $e) => array_intersect_key($e, array_flip(['date', 'title', 'summary'])), array_slice($this->updateEntries(), 0, 3)),
            'lastRun' => Game::playableRun($request->cookie('gauntlet_run')),
        ]);
    }

    /** Every game set on Moor, side by side. */
    public function play(Request $request): Response
    {
        return Inertia::render('Play', ['champions' => $this->cast(), 'lastRun' => Game::playableRun($request->cookie('gauntlet_run'))]);
    }

    /** One Champion: who they are, and what they are in each game. */
    public function character(string $champion, Picks $picks, UnitRegistry $units): Response
    {
        $all = collect($this->registry->componentDetails('champions'))->values();
        $index = $all->search(fn (array $c) => $c['id'] === $champion);
        abort_if($index === false, 404);
        $c = $all[$index];
        $commander = collect($picks->all('commanders'))->firstWhere('id', $champion);
        $siege = json_decode((string) file_get_contents(resource_path('game/siege.json')), true, flags: JSON_THROW_ON_ERROR)['champions'][$champion] ?? null;
        $skirmish = SkirmishRules::default()->d['champions'][$champion] ?? null;
        $neighbour = fn (int $i) => ['id' => $all[($i + $all->count()) % $all->count()]['id'], 'name' => $all[($i + $all->count()) % $all->count()]['name']];

        return Inertia::render('Character', [
            'champion' => array_intersect_key($c, array_flip(['id', 'name', 'archetype', 'blurb', 'lore', 'quote', 'tips', 'stats', 'signature'])),
            'commander' => $commander === null ? null : [
                'text' => $commander['text'],
                'units' => collect($units->units())->where('theme', $champion)->sortBy('tier')->map(fn (array $u) => ['id' => $u['id'], 'name' => $u['name'], 'tier' => $u['tier']])->values(),
            ],
            'skirmish' => $skirmish === null ? null : array_intersect_key($skirmish, array_flip(['hp', 'speed', 'range', 'attack', 'ability', 'passive'])),
            'siege' => $siege === null ? null : ['text' => $siege['text'], 'range' => $siege['range']],
            // only the two signature cards it shows (the whole map is over 100 KB)
            'cards' => array_intersect_key($this->cardMap(), array_flip(array_filter([$c['signature']['action'] ?? null, $c['signature']['reaction'] ?? null]))),
            'previous' => $neighbour($index - 1),
            'next' => $neighbour($index + 1),
        ]);
    }

    /** @return list<array{id: string, name: string, archetype: ?string, quote: ?string, blurb: ?string}> */
    private function cast(): array
    {
        return collect($this->registry->componentDetails('champions'))->map(fn (array $c) => [
            'id' => $c['id'], 'name' => $c['name'], 'archetype' => $c['archetype'] ?? null, 'quote' => $c['quote'] ?? null, 'blurb' => $c['blurb'] ?? null,
        ])->values()->all();
    }

    /** @return array{intro: string, sections: list<array<string, mixed>>} */
    private function loreData(): array
    {
        return json_decode((string) file_get_contents(resource_path('game/lore.json')), true, flags: JSON_THROW_ON_ERROR);
    }

    /** @return list<array<string, mixed>> newest first */
    private function updateEntries(): array
    {
        $entries = json_decode((string) file_get_contents(resource_path('game/updates.json')), true);
        usort($entries, fn ($a, $b) => strcmp($b['date'], $a['date']));

        return $entries;
    }

    /** The card duel's own landing page. */
    public function holdfast(): Response
    {
        return Inertia::render('Holdfast/Home', ['champions' => collect($this->registry->componentDetails('champions'))->map(fn (array $c) => [
            'id' => $c['id'], 'name' => $c['name'], 'archetype' => $c['archetype'] ?? null, 'blurb' => $c['blurb'] ?? null, 'quote' => $c['quote'] ?? null, 'stats' => $c['stats'] ?? null,
        ])->values()]);
    }

    public function rules(): Response
    {
        $r = RuleSet::default();

        return Inertia::render('Rules', ['rules' => [
            'startingHand' => $r->startingHand, 'maxHandSize' => $r->maxHandSize, 'startingEnergy' => $r->startingEnergy, 'lateSeatTiles' => $r->lateSeatTiles,
            'energyPerTurn' => $r->energyPerTurn, 'energyCap' => $r->energyCap, 'victoryPercent' => $r->victoryTerritoryPercent, 'roundLimit' => $r->roundLimit, 'overloadFrom' => $r->overloadFromRound,
            'respawnPercent' => (int) round($r->respawnHealthFraction * 100), 'reactorEnergy' => $r->reactorEnergy, 'wellEnergy' => $r->wellEnergy,
            'commsRadius' => $r->commsRadius, 'mineDamage' => $r->mineDamage, 'equipmentSlots' => $r->equipmentSlots,
            'collisionDamage' => $r->collisionDamage, 'tilesLostPerDeath' => $r->tilesLostPerDeath,
            'boards' => collect($r->boardRadiusByPlayers)->map(fn (int $radius, int $players) => ['players' => $players, 'hexes' => 3 * $radius * ($radius + 1) + 1])->values(),
        ]]);
    }

    public function characters(Picks $picks, UnitRegistry $units): Response
    {
        // what each Champion is in Gauntlet: a Commander, with a theme of units
        $commanders = collect($picks->all('commanders'))->keyBy('id');
        $themes = collect($units->units())->groupBy('theme');
        $roles = [];
        foreach ($commanders as $id => $c) {
            $roles[$id] = ['text' => $c['text'], 'units' => collect($themes->get($id, []))->sortBy('tier')->map(fn (array $u) => ['name' => $u['name'], 'tier' => $u['tier']])->values()->all()];
        }

        return Inertia::render('Characters', [
            'commanderRoles' => $roles,
            'champions' => $this->registry->componentDetails('champions'),
            'coaches' => $this->registry->componentDetails('coaches'),
            'sponsors' => $this->registry->componentDetails('sponsors'),
            'cards' => $this->cardMap(),
        ]);
    }

    public function cards(): Response
    {
        $owners = [];
        foreach (['champions' => 'Champion', 'coaches' => 'Coach', 'sponsors' => 'Sponsor'] as $kind => $label) {
            foreach ($this->registry->componentDetails($kind) as $pack) {
                foreach ($pack['cards'] as $entry) {
                    $owners[$entry['id']][] = ['kind' => $label, 'id' => $pack['id'], 'name' => $pack['name']];
                }
                foreach ($pack['signature'] ?? [] as $sig) {
                    if (is_string($sig)) {
                        $owners[$sig][] = ['kind' => $label, 'id' => $pack['id'], 'name' => $pack['name']];
                    }
                }
            }
        }

        return Inertia::render('Cards', ['cards' => array_values($this->cardMap()), 'owners' => $owners]);
    }

    /** What changed lately, newest first (edit resources/game/updates.json). */
    public function updates(): Response
    {
        return Inertia::render('Updates', ['entries' => $this->updateEntries()]);
    }

    /** The Archive: story documents that unlock as the signed-in player plays (resources/game/archive.json). */
    public function archive(Request $request): Response
    {
        return Inertia::render('Archive', ['archive' => Archive::default()->view($request->user())]);
    }

    /** The world and its story (resources/game/lore.json; the long version is docs/LORE.md). */
    public function lore(): Response
    {
        return Inertia::render('Lore', ['lore' => $this->loreData(), 'champions' => $this->cast()]);
    }

    /** Who made the art and under what licence (the card icons from game-icons.net need a credit). */
    public function credits(): Response
    {
        $data = json_decode((string) file_get_contents(resource_path('game/card_icon_credits.json')), true);
        $cards = $this->cardMap();
        $count = [];
        $unitIcons = json_decode((string) file_get_contents(resource_path('game/unit_icon_credits.json')), true)['icons'];
        $traitIcons = json_decode((string) file_get_contents(resource_path('game/trait_icon_credits.json')), true)['icons'];
        $itemIcons = json_decode((string) file_get_contents(resource_path('game/item_icon_credits.json')), true)['icons'];
        foreach ([...$data['icons'], ...$unitIcons, ...$traitIcons, ...$itemIcons] as $icon) {
            $count[$icon['author']] = ($count[$icon['author']] ?? 0) + 1;
        }

        return Inertia::render('Credits', [
            'source' => $data['source'],
            'license' => $data['license'],
            'authors' => array_map(fn ($a) => [...$a, 'icons' => $count[$a['id']] ?? 0], $data['authors']),
            'cardCount' => count($cards),
            'unitCount' => count($unitIcons),
            'traitCount' => count($traitIcons),
            'itemCount' => count($itemIcons),
        ]);
    }

    /** One card on its own, at a fixed size, for the card image export. */
    public function printCard(string $card): Response
    {
        $cards = $this->cardMap();
        abort_unless(isset($cards[$card]), 404);

        return Inertia::render('CardPrint', ['card' => $cards[$card]]);
    }

    /** @return array<string, array<string, mixed>> */
    private function cardMap(): array
    {
        return array_map(fn ($c) => [...$c->toArray(), 'flavor' => $c->flavor], $this->registry->cards());
    }
}
