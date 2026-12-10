<?php

use App\Game\Cards\CardRegistry;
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
    expect($credits)->toHaveCount(32);
});

it('counts the unit icons in each author\'s total on the credits page', function () {
    $this->get(route('credits'))->assertInertia(fn ($page) => $page->where('unitCount', 32));
});
