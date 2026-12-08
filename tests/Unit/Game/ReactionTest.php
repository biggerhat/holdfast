<?php

use App\Game\Cards\CardRegistry;
use App\Game\Cards\CardTarget;
use App\Game\Engine\GameMatch;
use App\Game\Engine\RuleViolation;
use App\Game\Hex\Hex;

it('opens a window for the player a card affects, before anything happens to them', function () {
    $m = rtable([1 => ['energy-strike'], 2 => ['brace']]);
    $events = strike($m);
    expect(rtypes($events))->toBe(['card_played', 'reaction_window_opened'])
        ->and($m->reactionResponder())->toBe(2)
        ->and($m->players[2]->health)->toBe(14);          // not yet
    expect($events[1]->data)->toMatchArray(['player' => 2, 'source' => 1, 'card' => 'energy-strike']);
});

it('opens the window even when the target holds no Reaction, so nothing is revealed', function () {
    $m = rtable([1 => ['energy-strike'], 2 => []]);
    strike($m);
    expect($m->reactionResponder())->toBe(2);
});

it('freezes everything else while a window is open', function () {
    $m = rtable([1 => ['energy-strike', 'plan-ahead'], 2 => ['brace']]);
    strike($m);
    foreach ([
        fn () => $m->playCard(1, 2),
        fn () => $m->endTurn(1),
        fn () => $m->move(1, [new Hex(2, 0)]),
        fn () => $m->endMovePhase(1),
    ] as $try) {
        expect($try)->toThrow(RuleViolation::class, 'Waiting for a response');
    }
});

it('applies the card in full when the target passes', function () {
    $m = rtable([1 => ['energy-strike'], 2 => ['brace']]);
    strike($m);
    $events = $m->passReaction(2);
    expect($m->players[2]->health)->toBe(11)->and($m->pending)->toBeNull()
        ->and(rtypes($events))->toBe(['reaction_passed', 'damage_dealt']);
});

it('lets a Reaction reduce the damage, costing Energy and the card', function () {
    $m = rtable([1 => ['energy-strike'], 2 => ['brace']]);
    strike($m);
    $energy = $m->players[2]->energy;
    $events = $m->react(2, 1);
    expect($m->players[2]->health)->toBe(13)               // 3 - 2 = 1 damage
        ->and($m->players[2]->energy)->toBe($energy - 1)
        ->and($m->players[2]->deck->discard)->toBe([1])->and($m->players[2]->deck->hand)->toBe([])
        ->and(rtypes($events))->toContain('reaction_played', 'damage_reduced')
        ->and($events[0]->isPublic())->toBeTrue()->and($events[0]->data['card'])->toBe('brace')
        ->and($m->pending)->toBeNull();
});

it('lets a bigger shield prevent all of a small hit', function () {
    $m = rtable([1 => ['energy-strike'], 2 => ['emergency-shield']]);
    $m->players[2]->energy = 4;
    strike($m);
    $m->react(2, 1);
    expect($m->players[2]->health)->toBe(14)->and($m->players[2]->energy)->toBe(2);
});

it('allows only one Reaction per window: no chains', function () {
    $m = rtable([1 => ['energy-strike'], 2 => ['brace', 'brace']]);
    strike($m);
    $m->react(2, 1);
    expect(fn () => $m->react(2, 2))->toThrow(RuleViolation::class, 'nothing to respond to')
        ->and($m->players[2]->deck->hand)->toBe([2]);
});

it('saves a Champion from a lethal hit', function () {
    $m = rtable([1 => ['energy-strike'], 2 => ['brace']]);
    $m->players[2]->health = 3;
    strike($m);
    $m->react(2, 1);
    expect($m->players[2]->health)->toBe(2)->and($m->players[2]->isAlive())->toBeTrue();
});

it('still defeats a Champion that passes on a lethal hit', function () {
    $m = rtable([1 => ['energy-strike'], 2 => ['brace']]);
    $m->players[2]->health = 3;
    strike($m);
    $m->passReaction(2);
    expect($m->players[2]->isAlive())->toBeFalse();
});

it('cancels a card with Interrupt, though its Energy is spent', function () {
    $m = rtable([1 => ['energy-strike'], 2 => ['interrupt']]);
    $spent = $m->players[1]->energy;
    strike($m);
    $m->react(2, 1);
    expect($m->players[2]->health)->toBe(14)->and($m->players[1]->energy)->toBe($spent - 1)->and($m->players[1]->deck->discard)->toBe([1]);
});

it('cannot cancel a High Stakes card', function () {
    $m = rtable([1 => ['crushing-blow'], 2 => ['interrupt']]);
    $m->players[2]->hex = new Hex(2, 0);
    $m->playCard(1, 1, new CardTarget(player: 2));
    expect(fn () => $m->react(2, 1))->toThrow(RuleViolation::class, 'high stakes')
        ->and($m->players[2]->energy)->toBe(3)->and($m->players[2]->deck->hand)->toBe([1]);
    $m->passReaction(2);
    expect($m->stage())->toBe('struggle');                 // a High Stakes card is now fought over
    $m->concede(2);                                        // giving up hands the attacker their prize: 5 + 3
    expect($m->players[2]->health)->toBe(6);
});

it('draws a card for the Injunction on top of cancelling', function () {
    $m = rtable([1 => ['energy-strike'], 2 => ['corporate-lawyers']]);
    $m->players[2]->energy = 4;
    strike($m);
    $before = count($m->players[2]->deck->draw);
    $m->react(2, 1);
    expect($m->players[2]->health)->toBe(14)->and($m->players[2]->deck->hand)->toHaveCount(1)->and(count($m->players[2]->deck->draw))->toBe($before - 1);
});

it('makes a retreating Champion dodge a card that is now out of range', function () {
    $m = rtable([1 => ['energy-strike'], 2 => ['fall-back']]);
    $m->players[2]->hex = new Hex(2, 0);
    $m->playCard(1, 1, new CardTarget(player: 2));
    $events = $m->react(2, 1, new Hex(1, 0)); // 3,0 -> 1,0 is 2 away: range 1 no longer reaches
    expect($m->players[2]->hex->key())->toBe('1,0')->and($m->players[2]->health)->toBe(14)
        ->and(rtypes($events))->toContain('champion_moved', 'action_fizzled');
});

it('lets a retreating Champion still be hit by a long-range card', function () {
    $m = rtable([1 => ['orbital-strike'], 2 => ['fall-back']]);
    $m->players[2]->hex = new Hex(1, 0);
    $m->playCard(1, 1, new CardTarget(player: 2));
    $m->react(2, 1, new Hex(0, 0)); // 3 away: still in orbital range 3
    $m->concede(2);
    expect($m->players[2]->health)->toBe(8);   // 4 + 2 for the attacker's win
});

it('claims the tile a Champion retreats onto, since movement claims ground', function () {
    $m = rtable([1 => ['energy-strike'], 2 => ['fall-back']]);
    $m->players[2]->hex = new Hex(2, 0);
    $m->board->claim(new Hex(1, 0), 1);
    $m->playCard(1, 1, new CardTarget(player: 2));
    $m->react(2, 1, new Hex(1, 0));
    expect($m->board->ownerOf(new Hex(1, 0)))->toBe(2);
});

it('rejects a bad retreat without spending anything', function (?Hex $choice) {
    $m = rtable([1 => ['energy-strike'], 2 => ['fall-back']]);
    $m->players[2]->hex = new Hex(2, 0);
    $m->playCard(1, 1, new CardTarget(player: 2));
    expect(fn () => $m->react(2, 1, $choice))->toThrow(RuleViolation::class, 'retreat')
        ->and($m->players[2]->energy)->toBe(3)->and($m->players[2]->deck->hand)->toBe([1])->and($m->reactionResponder())->toBe(2);
})->with([
    'none given' => [null],
    'not adjacent' => [new Hex(0, 0)],
    'occupied by the attacker' => [new Hex(3, 0)],
    'off the board' => [new Hex(9, 9)],
]);

it('refuses a Reaction the player cannot pay for, cannot answer with, or does not hold', function () {
    $m = rtable([1 => ['energy-strike'], 2 => ['emergency-shield', 'plan-ahead']]);
    strike($m);
    $m->players[2]->energy = 1;
    expect(fn () => $m->react(2, 1))->toThrow(RuleViolation::class, 'Energy')        // shield costs 2
        ->and(fn () => $m->react(2, 2))->toThrow(RuleViolation::class, 'Only a Reaction')
        ->and(fn () => $m->react(2, 99))->toThrow(RuleViolation::class, 'not in your hand')
        ->and(fn () => $m->react(1, 1))->toThrow(RuleViolation::class, 'not your turn to respond');
});

it('asks each affected player in turn order and resolves once, with each one’s own answer', function () {
    $m = rtable([1 => ['shockwave'], 2 => ['brace'], 3 => []], players: 3);
    $m->players[2]->hex = $m->players[1]->hex->neighbor(3);
    $m->players[3]->hex = $m->players[1]->hex->neighbor(2);
    $m->playCard(1, 1);
    expect($m->reactionResponder())->toBe(2);
    $m->react(2, 1);
    expect($m->reactionResponder())->toBe(3)->and($m->players[2]->health)->toBe(14)->and($m->players[3]->health)->toBe(14); // still waiting
    $m->passReaction(3);
    expect($m->players[2]->health)->toBe(14)    // shockwave 2, brace 2
        ->and($m->players[3]->health)->toBe(12) // shockwave 2, no answer
        ->and($m->pending)->toBeNull();
});

it('does not ask players the card does not touch', function () {
    $m = rtable([1 => ['shockwave']], players: 3);
    $m->players[2]->hex = $m->players[1]->hex->neighbor(3);   // adjacent
    // player 3 stays at their corner, far away
    $m->playCard(1, 1);
    expect($m->reactionResponder())->toBe(2);
    $m->passReaction(2);
    expect($m->pending)->toBeNull()->and($m->players[3]->health)->toBe(14);
});

it('plays a card that affects nobody else straight away', function () {
    $m = rtable([1 => ['plan-ahead']]);
    expect(rtypes($m->playCard(1, 1)))->not->toContain('reaction_window_opened')->and($m->pending)->toBeNull();
    $m = rtable([1 => ['shockwave']]); // nobody adjacent
    expect(rtypes($m->playCard(1, 1)))->not->toContain('reaction_window_opened')->and($m->pending)->toBeNull();
});

it('can be closed by the server when the responder runs out of time', function () {
    $m = rtable([1 => ['energy-strike'], 2 => ['brace']]);
    strike($m);
    $events = $m->forcePass();
    expect(rtypes($events))->toBe(['reaction_timed_out', 'damage_dealt'])->and($m->players[2]->health)->toBe(11)->and($m->pending)->toBeNull();
    expect(fn () => $m->forcePass())->toThrow(RuleViolation::class);
});

it('reports what each card can do while a window is open', function () {
    $m = rtable([1 => ['energy-strike', 'plan-ahead'], 2 => ['fall-back', 'plan-ahead', 'emergency-shield']]);
    strike($m);
    expect($m->cardOptions(1, 2)['reason'])->toBe('Waiting for a response.')                  // the attacker can do nothing
        ->and($m->cardOptions(2, 2)['reason'])->toBe('Only a Reaction can be played now.')    // nor can the responder play ordinary cards
        ->and($m->cardOptions(2, 3)['playable'])->toBeTrue();                                  // 4 Energy covers the shield's 2
    $m->players[2]->energy = 1;
    expect($m->cardOptions(2, 3))->toMatchArray(['playable' => false, 'reason' => 'Not enough Energy.']);
});

it('lists legal retreat hexes in the responder’s options', function () {
    $m = rtable([1 => ['energy-strike'], 2 => ['fall-back']]);
    strike($m);
    $o = $m->cardOptions(2, 1);
    expect($o['playable'])->toBeTrue()->and($o['hexes'])->toContain('1,0')->not->toContain('3,0');
});

it('survives being saved and reloaded in the middle of a window', function () {
    $r = CardRegistry::default();
    $m = rtable([1 => ['energy-strike'], 2 => ['brace']]);
    strike($m);
    $copy = GameMatch::fromArray(json_decode(json_encode($m->toArray()), true), $r);
    expect($copy->reactionResponder())->toBe(2)->and($copy->pending)->toBe($m->pending);
    $copy->react(2, 1);
    expect($copy->players[2]->health)->toBe(13);
});

it('validates reaction data when cards load', function (array $override, string $why) {
    $base = ['id' => 'r', 'name' => 'R', 'type' => 'reaction', 'cost' => 1, 'target' => 'none', 'trigger' => 'damaged', 'effects' => [['type' => 'reduce_damage', 'amount' => 1]]];
    expect(fn () => new CardRegistry([array_merge($base, $override)], []))->toThrow(InvalidArgumentException::class, $why);
})->with([
    'no trigger' => [['trigger' => null], 'trigger'],
    'bad trigger' => [['trigger' => 'whenever'], 'trigger'],
    'no effect' => [['effects' => []], 'at least one'],
    'action effect on a reaction' => [['effects' => [['type' => 'draw', 'amount' => 1]]], 'unknown reaction effect'],
    'no amount' => [['effects' => [['type' => 'reduce_damage']]], 'amount'],
    'bad answers' => [['answers' => ['nope']], 'contest class'],
]);
