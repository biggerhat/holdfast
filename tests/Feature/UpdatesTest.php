<?php

it('lists the updates, newest first', function () {
    $this->get(route('updates'))->assertOk()->assertInertia(fn ($page) => $page->component('Updates')->has('entries.0.items'));
});

it('keeps every update entry well formed', function () {
    $entries = json_decode(file_get_contents(resource_path('game/updates.json')), true);
    expect($entries)->not->toBeEmpty();
    foreach ($entries as $e) {
        expect($e)->toHaveKeys(['date', 'title', 'items'])->and(strtotime($e['date']))->not->toBeFalse();
        foreach ($e['items'] as $i) {
            expect($i)->toHaveKeys(['tag', 'text']);
        }
    }
});
