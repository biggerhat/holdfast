<?php

use App\Game\Cards\CardRegistry;
use App\Game\Gauntlet\Run\Items;
use App\Game\Gauntlet\UnitRegistry;

it('shows who made the card icons', function () {
    $this->get(route('credits'))->assertOk()->assertInertia(fn ($page) => $page->component('Credits')->where('source', 'https://game-icons.net')->has('authors'));
});

it('gives every card an icon, with its author credited', function () {
    $credits = json_decode(file_get_contents(resource_path('game/card_icon_credits.json')), true);
    $authors = array_column($credits['authors'], 'id');
    foreach (array_keys(CardRegistry::default()->cards()) as $id) {
        expect(is_file(resource_path("art/card-icons/{$id}.svg")))->toBeTrue("no icon for {$id}");
        expect($authors)->toContain($credits['icons'][$id]['author'] ?? '');
    }
});

it('gives every Gauntlet unit an icon, with its author credited', function () {
    $authors = array_column(json_decode(file_get_contents(resource_path('game/card_icon_credits.json')), true)['authors'], 'id');
    $credits = json_decode(file_get_contents(resource_path('game/unit_icon_credits.json')), true)['icons'];
    foreach (array_keys(UnitRegistry::default()->units()) as $id) {
        expect(is_file(resource_path("art/unit-icons/{$id}.svg")))->toBeTrue("no icon for unit {$id}");
        expect($authors)->toContain($credits[$id]['author'] ?? '');
    }
    expect($credits)->toHaveCount(41);
});

it('gives every Gauntlet trait an icon, with its author credited', function () {
    $authors = array_column(json_decode(file_get_contents(resource_path('game/card_icon_credits.json')), true)['authors'], 'id');
    $credits = json_decode(file_get_contents(resource_path('game/trait_icon_credits.json')), true)['icons'];
    foreach (array_keys(UnitRegistry::default()->traits()) as $id) {
        expect(is_file(resource_path("art/trait-icons/{$id}.svg")))->toBeTrue("no icon for trait {$id}");
        expect($authors)->toContain($credits[$id]['author'] ?? '');
    }
    // two traits never share an icon, so each reads at a glance
    expect(array_unique(array_column($credits, 'icon')))->toHaveCount(count($credits));
});

it('gives every Gauntlet item an icon, with its author credited', function () {
    $authors = array_column(json_decode(file_get_contents(resource_path('game/card_icon_credits.json')), true)['authors'], 'id');
    $credits = json_decode(file_get_contents(resource_path('game/item_icon_credits.json')), true)['icons'];
    foreach (array_column(Items::default()->all(), 'id') as $id) {
        expect(is_file(resource_path("art/item-icons/{$id}.svg")))->toBeTrue("no icon for item {$id}");
        expect($authors)->toContain($credits[$id]['author'] ?? '');
    }
    expect(array_unique(array_column($credits, 'icon')))->toHaveCount(count($credits));
});

it('counts the unit icons in each author\'s total on the credits page', function () {
    $this->get(route('credits'))->assertInertia(fn ($page) => $page->where('unitCount', 41)->where('traitCount', 17)->where('itemCount', 18));
});
