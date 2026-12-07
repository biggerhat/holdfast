<?php

use App\Game\Cards\CardRegistry;
use App\Game\Cards\CardType;

it('loads every shipped card and pack, with 20 cards per pack', function () {
    $r = CardRegistry::default();
    expect($r->cards())->not->toBeEmpty()
        ->and($r->componentIds('champions'))->toBe(['warden', 'marksman', 'shade', 'graviton', 'revenant', 'rootwarden', 'swarmkeeper', 'aeronaut'])
        ->and($r->componentIds('coaches'))->toBe(['commander', 'saboteur', 'gravimetrist', 'ghost-operator', 'celebrity-general', 'machine-oracle'])
        ->and($r->componentIds('sponsors'))->toBe(['helix-dynamics', 'ironclad-industries', 'frontier-extraction', 'black-ledger', 'prometheus-initiative', 'galaxy-entertainment']);
});

it('builds a 60-card deck matching the guide mix', function () {
    $r = CardRegistry::default();
    $deck = $r->buildDeck('warden', 'commander', 'ironclad-industries');
    expect($deck->total())->toBe(60)->and($deck->draw)->toHaveCount(60);

    $byType = array_count_values(array_map(fn ($def) => $r->card($def)->type->value, $deck->cards));
    // a healthy mix: plenty of Actions, some Reactions, some Items
    expect(array_sum($byType))->toBe(60)->and($byType[CardType::Action->value])->toBeGreaterThan(15)
        ->and($byType[CardType::Reaction->value])->toBeGreaterThan(5)->and($byType[CardType::Item->value])->toBeGreaterThan(3);
});

it('reads Champion stats from the pack', function () {
    $s = CardRegistry::default()->championStats('warden');
    expect([$s->health, $s->speed, $s->range])->toBe([14, 2, 1]);
});

it('rejects a pack that is not 20 cards', function () {
    $card = ['id' => 'a', 'name' => 'A', 'type' => 'action', 'cost' => 1, 'target' => 'self', 'effects' => [['type' => 'draw', 'amount' => 1]]];
    new CardRegistry([$card], ['coaches' => [['id' => 'c', 'cards' => ['a' => 19]]]]);
})->throws(InvalidArgumentException::class, 'must have 20');

it('rejects bad card data at load time', function (array $override, string $why) {
    $base = ['id' => 'x', 'name' => 'X', 'type' => 'action', 'cost' => 1, 'target' => 'enemy', 'effects' => [['type' => 'damage', 'amount' => 2]]];
    expect(fn () => new CardRegistry([array_merge($base, $override)], []))->toThrow(InvalidArgumentException::class, $why);
})->with([
    'bad type' => [['type' => 'spell'], 'unknown type'],
    'negative cost' => [['cost' => -1], 'cost'],
    'no effects' => [['effects' => []], 'at least one effect'],
    'unknown effect' => [['effects' => [['type' => 'explode', 'amount' => 1]]], 'unknown effect'],
    'missing amount' => [['effects' => [['type' => 'damage']]], 'amount'],
    'damage with no enemy' => [['target' => 'self', 'effects' => [['type' => 'damage', 'amount' => 1]]], 'aims at its target'],
    'tile effect on enemy card' => [['effects' => [['type' => 'claim_tile', 'amount' => 0]]], 'tile target'],
]);

it('rejects duplicate card ids', function () {
    $card = ['id' => 'a', 'type' => 'action', 'cost' => 1, 'target' => 'self', 'effects' => [['type' => 'draw', 'amount' => 1]]];
    new CardRegistry([$card, $card], []);
})->throws(InvalidArgumentException::class, 'Duplicate');
