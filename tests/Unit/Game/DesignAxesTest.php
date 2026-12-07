<?php

use App\Game\Cards\Axes;
use App\Game\Cards\CardRegistry;

/** The design principle: Champions change how you use the board, Coaches how you decide, Sponsors how you manage resources. */
function axisOwners(): array
{
    $r = CardRegistry::default();
    $users = [];
    foreach (array_keys(Axes::OF_KIND) as $kind) {
        foreach ($r->componentDetails($kind) as $pack) {
            foreach ($pack['cards'] as $c) {
                $users[$c['id']][] = $pack['id'];
            }
            foreach ($pack['signature'] ?? [] as $sig) {
                if (is_string($sig)) {
                    $users[$sig][] = $pack['id'];
                }
            }
        }
    }

    return [$r, $users];
}

it('keeps every pack\'s own cards on its axis', function (string $kind) {
    [$r, $users] = axisOwners();
    $off = [];
    foreach ($r->componentDetails($kind) as $pack) {
        $mine = array_filter(array_merge(array_column($pack['cards'], 'id'), array_filter($pack['signature'] ?? [], 'is_string')), fn ($id) => count($users[$id]) === 1);
        foreach ($mine as $id) {
            $axis = Axes::ofCard($r->card($id));
            if ($axis !== null && $axis !== Axes::OF_KIND[$kind]) {
                $off[] = "{$pack['id']}/{$id} is a {$axis} card";
            }
        }
    }
    expect($off)->toBe([]);
})->with(['champions', 'coaches', 'sponsors']);

it('gives every pack a real share of cards that are about its axis', function () {
    [$r, $users] = axisOwners();
    foreach (Axes::OF_KIND as $kind => $axis) {
        foreach ($r->componentDetails($kind) as $pack) {
            $on = array_sum(array_map(fn ($c) => Axes::ofCard($r->card($c['id'])) === $axis ? $c['count'] : 0, $pack['cards']));
            expect($on)->toBeGreaterThanOrEqual($kind === 'champions' ? 8 : 7, "{$pack['id']} has only {$on} cards on the {$axis} axis");
        }
    }
});
