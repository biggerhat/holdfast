<?php

use Inertia\Testing\AssertableInertia as Assert;

it('shows the rules page to anyone', function () {
    $this->get('/rules')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Rules')->where('rules.energyCap', 6)->has('rules.boards', 5));
});

it('lists every champion with its deck and every card with who owns it', function () {
    $this->get('/characters')->assertOk()->assertInertia(fn (Assert $p) => $p
        ->component('Characters')->has('champions', 8)->has('coaches', 6)->has('sponsors', 6)
        ->where('champions.0.cards.0.id', fn ($id) => is_string($id)));

    $this->get('/cards')->assertOk()->assertInertia(fn (Assert $p) => $p
        ->component('Cards')->has('cards')->has('owners.energy-strike'));
});
