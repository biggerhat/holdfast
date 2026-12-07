<?php

use App\Game\Cards\CardTarget;
use App\Game\Engine\RuleViolation;
use App\Game\Hex\Hex;

it('discards a card from hand for the Energy printed on it', function () {
    $m = rtable([1 => ['brace', 'energy-strike']]);   // Brace pitches for 2
    $m->players[1]->energy = 1;
    $events = $m->pitch(1, 1);
    expect(rtypes($events))->toBe(['card_pitched'])->and($m->players[1]->energy)->toBe(3)
        ->and($m->players[1]->deck->inHand(1))->toBeFalse()->and($m->players[1]->deck->discard)->toContain(1)
        ->and($events[0]->data['gained'])->toBe(2);
});

it('allows one pitch a turn, and resets it next turn', function () {
    $m = rtable([1 => ['brace', 'brace', 'brace']]);
    $m->players[1]->energy = 0;
    $m->pitch(1, 1);
    expect($m->pitchesLeft(1))->toBe(0)->and(fn () => $m->pitch(1, 2))->toThrow(RuleViolation::class, 'already pitched');
    $m->endTurn(1);
    $m->endTurn(2);
    expect($m->pitchesLeft(1))->toBe(1);
    $m->pitch(1, 2);
    expect($m->players[1]->energy)->toBeGreaterThanOrEqual(2);
});

it('does not allow pitching a card with no pitch value, someone else\'s card, or out of turn', function () {
    $m = rtable([1 => ['crushing-blow', 'brace'], 2 => ['brace']]);
    expect(fn () => $m->pitch(1, 1))->toThrow(RuleViolation::class, 'cannot be pitched')
        ->and(fn () => $m->pitch(1, 99))->toThrow(RuleViolation::class, 'not in your hand')
        ->and(fn () => $m->pitch(2, 1))->toThrow(RuleViolation::class);
});

it('cannot be done while a card is waiting for an answer', function () {
    $m = rtable([1 => ['energy-strike', 'brace'], 2 => []]);
    $m->players[2]->hex = new Hex(2, 0);
    $m->playCard(1, 1, new CardTarget(player: 2));
    expect($m->pitchesLeft(1))->toBe(0)->and(fn () => $m->pitch(1, 2))->toThrow(RuleViolation::class);
});

it('is capped by the Energy limit like any other gain', function () {
    $m = rtable([1 => ['brace']]);
    $m->players[1]->energy = 8;
    expect($m->pitch(1, 1)[0]->data['gained'])->toBe(0)->and($m->players[1]->energy)->toBe(8);
});

it('gives every shipped card an explicit pitch value', function () {
    foreach (json_decode(file_get_contents(__DIR__.'/../../../resources/game/cards.json'), true) as $card) {
        expect($card)->toHaveKey('pitch');
        expect($card['pitch'])->toBeInt()->toBeBetween(0, 2);
    }
});

it('lets the player asked to answer a card pitch one card to afford a Reaction', function () {
    $m = rtable([1 => ['energy-strike'], 2 => ['emergency-shield', 'brace']]);
    $m->players[2]->hex = new Hex(2, 0);
    $m->players[2]->energy = 0;
    expect($m->pitchesLeft(2))->toBe(0)->and(fn () => $m->pitch(2, 1))->toThrow(RuleViolation::class, 'own turn, or when');
    $m->playCard(1, 1, new CardTarget(player: 2));
    expect($m->pitchesLeft(2))->toBe(1)->and($m->pitchesLeft(1))->toBe(0);
    $m->pitch(2, 2);                            // Brace pitches for 2
    expect($m->players[2]->energy)->toBe(2)->and($m->pitchesLeft(2))->toBe(0)
        ->and($m->cardOptions(2, 1)['playable'])->toBeTrue()      // Emergency Shield (2) is now affordable
        ->and(fn () => $m->pitch(2, 1))->toThrow(RuleViolation::class, 'already pitched');
    $m->react(2, 1);
    expect($m->players[2]->energy)->toBe(0);
});

it('gives the off-turn pitch back on every new turn', function () {
    $m = rtable([1 => ['energy-strike', 'energy-strike'], 2 => ['brace', 'brace', 'brace']]);
    $m->players[2]->hex = new Hex(2, 0);
    $m->playCard(1, 1, new CardTarget(player: 2));
    $m->pitch(2, 1);
    $m->passReaction(2);
    $m->endTurn(1);
    $m->endTurn(2);
    $m->endMovePhase(1);
    $m->playCard(1, 2, new CardTarget(player: 2));
    expect($m->pitchesLeft(2))->toBe(1);
});

it('does not let the attacker or a bystander pitch in the middle of a window', function () {
    $m = rtable([1 => ['energy-strike', 'brace'], 2 => ['brace']]);
    $m->players[2]->hex = new Hex(2, 0);
    $m->playCard(1, 1, new CardTarget(player: 2));
    expect(fn () => $m->pitch(1, 2))->toThrow(RuleViolation::class, 'Answer the open card');
});

it('does not allow pitching during a Power Struggle', function () {
    $m = rtable([1 => ['crushing-blow'], 2 => ['brace']]);
    $m->players[2]->hex = new Hex(2, 0);
    $m->playCard(1, 1, new CardTarget(player: 2));
    $m->passReaction(2);
    expect($m->stage())->toBe('struggle')->and($m->pitchesLeft(2))->toBe(0);
});
