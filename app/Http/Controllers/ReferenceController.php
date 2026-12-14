<?php

namespace App\Http\Controllers;

use App\Game\Cards\CardRegistry;
use App\Game\Gauntlet\Run\Picks;
use App\Game\Gauntlet\UnitRegistry;
use App\Game\Rules\RuleSet;
use App\Models\Game;
use App\Services\Lore\Archive;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Public pages that explain the game: no seat or account needed. */
class ReferenceController extends Controller
{
    public function __construct(private readonly CardRegistry $registry) {}

    /** The front door: both games, and the Champions they share. */
    public function home(Request $request, Picks $picks, UnitRegistry $units): Response
    {
        $commanders = collect($picks->all('commanders'))->keyBy('id');
        $themes = collect($units->units())->groupBy('theme');

        return Inertia::render('Welcome', [
            'champions' => collect($this->registry->componentDetails('champions'))->map(fn (array $c) => [
                'id' => $c['id'], 'name' => $c['name'], 'archetype' => $c['archetype'] ?? null,
                'commander' => $commanders->get($c['id'])['text'] ?? null, 'units' => count($themes->get($c['id'], [])),
            ])->values(),
            'lastRun' => Game::playableRun($request->cookie('gauntlet_run')),
        ]);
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
        $entries = json_decode((string) file_get_contents(resource_path('game/updates.json')), true);
        usort($entries, fn ($a, $b) => strcmp($b['date'], $a['date']));

        return Inertia::render('Updates', ['entries' => $entries]);
    }

    /** The Archive: story documents that unlock as the signed-in player plays (resources/game/archive.json). */
    public function archive(Request $request): Response
    {
        return Inertia::render('Archive', ['archive' => Archive::default()->view($request->user())]);
    }

    /** The world and its story (resources/game/lore.json; the long version is docs/LORE.md). */
    public function lore(): Response
    {
        return Inertia::render('Lore', ['lore' => json_decode((string) file_get_contents(resource_path('game/lore.json')), true, flags: JSON_THROW_ON_ERROR)]);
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
