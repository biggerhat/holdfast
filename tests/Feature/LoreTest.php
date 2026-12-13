<?php

it('shows the lore page', function () {
    $this->get(route('lore'))->assertOk()->assertInertia(fn ($page) => $page->component('Lore')->has('lore.intro')->has('lore.sections.0.title'));
});

it('keeps the lore well formed', function () {
    $lore = json_decode(file_get_contents(resource_path('game/lore.json')), true, flags: JSON_THROW_ON_ERROR);
    expect($lore['intro'])->toBeString()->not->toBeEmpty();
    $ids = [];
    foreach ($lore['sections'] as $s) {
        expect($s)->toHaveKeys(['id', 'title'])->and($s['paragraphs'] ?? $s['entries'] ?? null)->not->toBeNull();
        $ids[] = $s['id'];
        foreach ($s['entries'] ?? [] as $e) {
            expect($e)->toHaveKeys(['name', 'text']);
        }
    }
    expect($ids)->toEqual(array_unique($ids));
});

it('gives every Gauntlet unit, boss and relic a line of story', function () {
    $dir = resource_path('game/gauntlet/');
    $read = fn (string $file, ?string $key = null) => ($json = json_decode(file_get_contents($dir.$file), true)) && $key ? $json[$key] : $json;
    foreach ([...$read('units.json'), ...$read('bosses.json', 'bosses'), ...$read('relics.json', 'relics')] as $thing) {
        expect($thing['flavor'] ?? '')->toBeString()->not->toBeEmpty("{$thing['id']} has no flavor line");
    }
});
