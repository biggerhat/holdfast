<?php

use App\Game\Cards\CardDefinition;
use App\Game\Cards\CardRegistry;
use App\Game\Cards\CardTarget;
use App\Game\Engine\GameMatch;
use App\Game\Engine\RuleViolation;
use App\Game\Hex\Hex;

function eqTable(array $hand, array $enemyHand = []): GameMatch
{
    $m = rtable([1 => $hand, 2 => $enemyHand]);
    $m->players[1]->hex = new Hex(1, 0);
    $m->players[2]->hex = new Hex(3, -1);
    $m->players[1]->energy = 10;   // enough to put several items down (set past the cap on purpose)

    return $m;
}

it('puts equipment into play instead of the discard pile, and applies its passive', function () {
    $m = eqTable(['servo-boots']);
    $energy = $m->players[1]->energy;
    $events = $m->playCard(1, 1);
    expect(rtypes($events))->toBe(['equipment_played'])
        ->and($m->players[1]->equipment)->toBe([['instance' => 1, 'card' => 'servo-boots', 'charge' => 0]])
        ->and($m->players[1]->deck->inHand(1))->toBeFalse()->and($m->players[1]->deck->discard)->not->toContain(1)
        ->and($m->speedOf(1))->toBe($m->players[1]->stats->speed + 1)
        ->and($m->players[1]->energy)->toBe($energy - 2);
});

it('limits a Champion to its equipment slots', function () {
    $m = eqTable(['servo-boots', 'targeting-scope', 'uplink', 'battery-pack']);
    foreach ([1, 2, 3] as $i) {
        $m->playCard(1, $i);
    }
    expect($m->cardOptions(1, 4)['playable'])->toBeFalse()
        ->and(fn () => $m->playCard(1, 4))->toThrow(RuleViolation::class, 'slots are full');
});

it('applies each kind of passive', function () {
    $m = eqTable(['targeting-scope', 'ablative-plating', 'uplink']);
    $before = [$m->rangeOf(1), $m->maxHandSize(1), $m->armorOf(1)];
    foreach ([1, 2, 3] as $i) {
        $m->playCard(1, $i);
    }
    expect([$m->rangeOf(1), $m->maxHandSize(1), $m->armorOf(1)])->toBe([$before[0] + 1, $before[1] + 1, $before[2] + 1]);
});

it('makes armor cut every hit', function () {
    $m = eqTable(['energy-strike']);
    $m->players[2]->equipment[] = ['instance' => 99, 'card' => 'ablative-plating', 'charge' => 0];
    $m->players[2]->hex = new Hex(2, 0);
    $hp = $m->players[2]->health;
    $m->playCard(1, 1, new CardTarget(player: 2));
    $m->passReaction(2);
    expect($hp - $m->players[2]->health)->toBe(2); // Energy Strike is 3
});

it('charges equipment with Energy, one for one', function () {
    $m = eqTable(['battery-pack']);
    $m->playCard(1, 1);
    $m->gainEnergy(1, 10);
    $e = $m->players[1]->energy;
    $events = $m->charge(1, 1, 3);
    expect(rtypes($events))->toBe(['equipment_charged'])->and($m->players[1]->equipment[0]['charge'])->toBe(3)
        ->and($m->players[1]->energy)->toBe($e - 3)
        ->and(fn () => $m->charge(1, 1, 0))->toThrow(RuleViolation::class)
        ->and(fn () => $m->charge(1, 77, 1))->toThrow(RuleViolation::class, 'no such equipment')
        ->and(fn () => $m->charge(1, 1, 99))->toThrow(RuleViolation::class, 'Energy');
});

it('cashes in charge for the effect, keeping the item if it is not consumed', function () {
    $m = eqTable(['battery-pack']);
    $m->playCard(1, 1);
    $m->gainEnergy(1, 10);
    $m->charge(1, 1, 5);
    $m->players[1]->energy = 0;
    expect(fn () => $m->cashIn(1, 1))->not->toThrow(RuleViolation::class);
    expect($m->players[1]->energy)->toBe(5)->and($m->players[1]->equipment[0]['charge'])->toBe(1)
        ->and(fn () => $m->cashIn(1, 1))->toThrow(RuleViolation::class, 'needs 4 charge');
});

it('discards a consumed item when cashed in', function () {
    $m = eqTable(['targeting-scope']);
    $m->playCard(1, 1);
    $m->charge(1, 1, 2);
    $events = $m->cashIn(1, 1);
    expect(rtypes($events))->toContain('equipment_cashed_in', 'equipment_removed')
        ->and($m->players[1]->equipment)->toBe([])->and($m->players[1]->deck->discard)->toContain(1)
        ->and($m->rangeOf(1))->toBe($m->players[1]->stats->range);
});

it('only charges and cashes in during your own Play phase', function () {
    $m = eqTable(['servo-boots']);
    $m->playCard(1, 1);
    $m->endTurn(1);
    expect(fn () => $m->charge(1, 1, 1))->toThrow(RuleViolation::class);
});

it('destroys a chosen piece of enemy equipment, putting it in their discard', function () {
    $m = eqTable(['sabotage']);
    $m->players[2]->equipment = [['instance' => 50, 'card' => 'uplink', 'charge' => 0], ['instance' => 51, 'card' => 'servo-boots', 'charge' => 2]];
    $m->players[2]->hex = new Hex(3, 0);
    expect($m->cardOptions(1, 1)['players'])->toBe([2])
        ->and(fn () => $m->playCard(1, 1, new CardTarget(player: 2)))->toThrow(RuleViolation::class, 'Choose a piece')
        ->and(fn () => $m->playCard(1, 1, new CardTarget(player: 2, item: 999)))->toThrow(RuleViolation::class, 'Choose a piece');
    $events = $m->playCard(1, 1, new CardTarget(player: 2, item: 51));
    $m->pending !== null && $m->passReaction(2);
    expect(array_column($m->players[2]->equipment, 'card'))->toBe(['uplink'])->and($m->players[2]->deck->discard)->toContain(51);
});

it('cannot target a Champion with no equipment', function () {
    $m = eqTable(['sabotage']);
    $m->players[2]->hex = new Hex(3, 0);
    expect($m->cardOptions(1, 1)['playable'])->toBeFalse();
});

it('keeps equipment through saving and reloading', function () {
    $m = eqTable(['uplink']);
    $m->playCard(1, 1);
    $m->charge(1, 1, 2);
    $copy = GameMatch::fromArray($m->toArray(), CardRegistry::default());
    expect($copy->players[1]->equipment)->toBe($m->players[1]->equipment)->and($copy->maxHandSize(1))->toBe($m->maxHandSize(1));
});

it('rejects malformed equipment cards at load', function () {
    $good = ['id' => 'x', 'name' => 'X', 'type' => 'item', 'subtype' => 'equipment', 'cost' => 1, 'target' => 'none', 'equipment' => ['passive' => [['stat' => 'speed', 'amount' => 1]]]];
    expect(fn () => CardDefinition::fromArray($good))->not->toThrow(InvalidArgumentException::class)
        ->and(fn () => CardDefinition::fromArray([...$good, 'equipment' => []]))->toThrow(InvalidArgumentException::class)
        ->and(fn () => CardDefinition::fromArray([...$good, 'equipment' => ['passive' => [['stat' => 'luck', 'amount' => 1]]]]))->toThrow(InvalidArgumentException::class)
        ->and(fn () => CardDefinition::fromArray([...$good, 'equipment' => ['cash_in' => ['cost' => 2, 'effects' => [['type' => 'heal', 'amount' => 2]]]]]))->toThrow(InvalidArgumentException::class);
});

it('has Heavy Armor take 2 off every hit', function () {
    $m = eqTable(['energy-strike']);
    $m->players[2]->equipment[] = ['instance' => 98, 'card' => 'heavy-armor', 'charge' => 0];
    $m->players[2]->hex = new Hex(2, 0);
    $hp = $m->players[2]->health;
    $m->playCard(1, 1, new CardTarget(player: 2));
    $m->passReaction(2);
    expect($hp - $m->players[2]->health)->toBe(1);
});

it('lets an Arc Emitter blast every adjacent enemy for its charge', function () {
    $m = eqTable(['arc-emitter']);
    $m->playCard(1, 1);
    $m->players[2]->hex = new Hex(2, 0);
    $hp = $m->players[2]->health;
    $m->charge(1, 1, 3);
    $m->cashIn(1, 1);
    expect($hp - $m->players[2]->health)->toBe(3)->and($m->pending)->toBeNull(); // a cash-in is not a card, so it cannot be answered
});

it('gives Command Post a bigger hand and a cash-in that draws three cards', function () {
    $m = eqTable(['command-post']);
    $before = $m->maxHandSize(1);
    $m->playCard(1, 1);
    expect($m->maxHandSize(1))->toBe($before + 1);
    $m->gainEnergy(1, 10);
    $m->charge(1, 1, 3);
    $hand = count($m->players[1]->deck->hand);
    $m->cashIn(1, 1);
    expect(count($m->players[1]->deck->hand))->toBe($hand + 3);
});
