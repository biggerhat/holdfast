<?php

use App\Game\Cards\CardRegistry;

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
