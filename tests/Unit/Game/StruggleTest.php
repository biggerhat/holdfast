<?php

use App\Game\Cards\CardRegistry;
use App\Game\Cards\CardTarget;
use App\Game\Engine\GameMatch;
use App\Game\Engine\RuleViolation;
use App\Game\Hex\Hex;

/** Player 1 plays $card on the adjacent player 2 and player 2 passes the response window. Energy: 1 has 6 after cost... set explicitly. */
function intoStruggle(string $card, array $hand2 = [], int $e1 = 8, int $e2 = 8, ?string $answer = 'pass'): GameMatch
{
    $m = rtable([1 => [$card], 2 => $hand2]);
    $m->players[2]->hex = new Hex(2, 0);
    $m->players[1]->energy = $e1;
    $m->players[2]->energy = $e2;
    $m->playCard(1, 1, new CardTarget(player: 2));
    if ($answer === 'pass') {
        $m->passReaction(2);
    }

    return $m;
}

it('starts a Power Struggle after the window for a High Stakes card, with the target to bid first', function () {
    $m = intoStruggle('crushing-blow'); // cost 3, so player 1 has 5 left
    expect($m->stage())->toBe('struggle')->and($m->reactionResponder())->toBe(2)->and($m->players[2]->health)->toBe(14)
        ->and($m->pending['struggle'])->toMatchArray(['attacker' => 1, 'defender' => 2, 'a_bid' => 0, 'd_bid' => 0, 'turn' => 2]);
});

it('gives the attacker their prize for free when the target concedes at once', function () {
    $m = intoStruggle('crushing-blow');
    $events = $m->concede(2);
    expect($m->players[2]->health)->toBe(6)          // 5 + 3
        ->and($m->players[1]->energy)->toBe(5)->and($m->players[2]->energy)->toBe(8)   // nobody paid anything
        ->and($m->pending)->toBeNull()
        ->and(rtypes($events))->toBe(['struggle_conceded', 'struggle_resolved', 'damage_dealt'])
        ->and($events[1]->data)->toMatchArray(['winner' => 1, 'attacker_spent' => 0, 'defender_spent' => 0]);
});

it('runs the bidding: each raise must beat the standing bid, and the loser pays too', function () {
    $m = intoStruggle('crushing-blow');   // attacker 5 Energy, defender 8
    $m->bid(2, 2);
    expect($m->reactionResponder())->toBe(1)->and($m->standingBid())->toBe(2);
    expect(fn () => $m->bid(1, 2))->toThrow(RuleViolation::class, 'more than 2')
        ->and(fn () => $m->bid(1, 1))->toThrow(RuleViolation::class, 'more than 2');
    $m->bid(1, 3);
    $events = $m->concede(2);                      // defender gives up: pays 2, attacker pays 3
    expect($m->players[1]->energy)->toBe(2)->and($m->players[2]->energy)->toBe(6)
        ->and($m->players[2]->health)->toBe(6)     // attacker won: 5 + 3
        ->and($events[1]->data)->toMatchArray(['winner' => 1, 'attacker_spent' => 3, 'defender_spent' => 2]);
});

it('gives the defender their prize when the attacker gives up', function () {
    $m = intoStruggle('crushing-blow');
    $m->bid(2, 1);
    $m->concede(1);                                // attacker pays 0, defender pays 1
    expect($m->players[2]->health)->toBe(12)       // 5 - 3
        ->and($m->players[2]->energy)->toBe(7)->and($m->players[1]->energy)->toBe(5);
});

it('lets a big enough prize wipe out the damage', function () {
    $m = intoStruggle('crushing-blow', ['brace'], answer: null);
    $m->react(2, 1);                               // brace: -2
    expect($m->stage())->toBe('struggle');
    $m->bid(2, 1);
    $m->concede(1);                                // defender wins: -3 more. 5 - 2 - 3 = 0
    expect($m->players[2]->health)->toBe(14);
});

it('rejects bids a player cannot make', function () {
    $m = intoStruggle('crushing-blow', e1: 8, e2: 3);
    expect(fn () => $m->bid(2, 4))->toThrow(RuleViolation::class, 'Energy')
        ->and(fn () => $m->bid(2, 0))->toThrow(RuleViolation::class, 'more than 0')
        ->and(fn () => $m->bid(1, 1))->toThrow(RuleViolation::class, 'not your turn to bid')
        ->and(fn () => $m->concede(1))->toThrow(RuleViolation::class, 'not your turn to bid')
        ->and($m->pending['struggle']['d_bid'])->toBe(0);
});

it('concedes for a player who cannot afford to raise', function () {
    $m = intoStruggle('crushing-blow', e1: 6, e2: 8);  // attacker has 3 left after the card
    $events = $m->bid(2, 3);                           // standing 3: attacker needs 4 but has 3
    expect($m->pending)->toBeNull()->and(rtypes($events))->toContain('struggle_bid', 'struggle_conceded', 'struggle_resolved')
        ->and($events[1]->data['automatic'])->toBeTrue()
        ->and($m->players[2]->energy)->toBe(5)             // defender won and paid 3
        ->and($m->players[2]->health)->toBe(12);           // reduce 3
});

it('concedes at once for a target with no Energy to bid', function () {
    $m = intoStruggle('crushing-blow', e2: 0);
    expect($m->pending)->toBeNull()->and($m->players[2]->health)->toBe(6);
});

it('escalates until someone cannot go on, and everyone pays their last bid', function () {
    $m = intoStruggle('crushing-blow', e1: 8, e2: 8); // attacker 5 after the card
    $m->bid(2, 1);
    $m->bid(1, 2);
    $m->bid(2, 3);
    $m->bid(1, 4);
    $m->bid(2, 5);                                     // attacker has 5: cannot beat 5, so concedes
    expect($m->pending)->toBeNull()
        ->and($m->players[2]->energy)->toBe(3)         // defender paid 5
        ->and($m->players[1]->energy)->toBe(1)         // attacker paid 4
        ->and($m->players[2]->health)->toBe(12);
});

it('locks everything else during a struggle', function () {
    $m = intoStruggle('crushing-blow', ['brace']);
    expect(fn () => $m->react(2, 1))->toThrow(RuleViolation::class, 'Power Struggle is under way')
        ->and(fn () => $m->passReaction(2))->toThrow(RuleViolation::class, 'Power Struggle is under way')
        ->and(fn () => $m->contest(2, 1))->toThrow(RuleViolation::class, 'Power Struggle is under way')
        ->and(fn () => $m->endTurn(1))->toThrow(RuleViolation::class, 'Waiting')
        ->and($m->cardOptions(2, 1)['reason'])->toBe('A Power Struggle is under way.')
        ->and($m->cardOptions(1, 2)['playable'])->toBeFalse();
});

it('does not allow bidding while a window is still open', function () {
    $m = rtable([1 => ['crushing-blow'], 2 => ['brace']]);
    $m->players[2]->hex = new Hex(2, 0);
    $m->playCard(1, 1, new CardTarget(player: 2));
    expect(fn () => $m->bid(2, 1))->toThrow(RuleViolation::class, 'no Power Struggle');
});

it('does not start a struggle for an uncontested card', function () {
    $m = rtable([1 => ['frag-grenade'], 2 => []]);
    $m->players[2]->hex = new Hex(2, 0);
    $m->playCard(1, 1, new CardTarget(player: 2));
    $m->passReaction(2);
    expect($m->pending)->toBeNull()->and($m->players[2]->health)->toBe(11);
});

it('does not start a struggle over a card that was cancelled or fizzled', function () {
    $m = rtable([1 => ['crushing-blow'], 2 => ['fall-back']]);
    $m->players[2]->hex = new Hex(2, 0);
    $m->playCard(1, 1, new CardTarget(player: 2));
    $events = $m->react(2, 1, new Hex(1, 0));
    expect($m->pending)->toBeNull()->and(rtypes($events))->toContain('action_fizzled')->not->toContain('struggle_started')
        ->and($m->players[2]->health)->toBe(14);

    $m = rtable([1 => ['energy-strike'], 2 => ['interrupt']]);
    $m->players[2]->hex = new Hex(2, 0);
    $m->playCard(1, 1, new CardTarget(player: 2));
    $m->react(2, 1);
    expect($m->pending)->toBeNull()->and($m->players[2]->health)->toBe(14);
});

describe('contesting a Contestable card', function () {
    it('lets the target start a struggle instead of answering, with their opening bid committed', function () {
        $m = intoStruggle('energy-strike', answer: null);
        $events = $m->contest(2, 1);
        expect($m->stage())->toBe('struggle')->and($m->reactionResponder())->toBe(1)
            ->and($m->pending['struggle'])->toMatchArray(['d_bid' => 1, 'a_bid' => 0, 'turn' => 1])
            ->and(rtypes($events))->toBe(['struggle_contested', 'struggle_started'])
            ->and($m->players[2]->health)->toBe(14);
    });

    it('resolves in the attacker’s favour with a bonus when the target gives up', function () {
        $m = intoStruggle('energy-strike', answer: null);
        $m->contest(2, 1);
        $m->bid(1, 2);          // attacker pays 2
        $m->concede(2);         // defender pays 1
        expect($m->players[2]->health)->toBe(10)    // 3 + 1
            ->and($m->players[2]->energy)->toBe(7)      // 8 - the 1 they committed
            ->and($m->players[1]->energy)->toBe(5);     // 8 - 1 for the card - 2 for the winning bid
    });

    it('lets the defender win it with a bigger bid and take less damage', function () {
        $m = intoStruggle('energy-strike', answer: null);
        $m->contest(2, 1);
        $m->concede(1);         // attacker gives up at once: pays nothing, defender pays 1
        expect($m->players[2]->health)->toBe(12)    // 3 - 1
            ->and($m->players[2]->energy)->toBe(7);
    });

    it('is the target’s one answer: they cannot also play a Reaction', function () {
        $m = intoStruggle('energy-strike', ['brace'], answer: null);
        $m->contest(2, 1);
        expect(fn () => $m->react(2, 1))->toThrow(RuleViolation::class);
        expect($m->players[2]->deck->hand)->toBe([1]);
    });

    it('is not available against High Stakes, to anyone but the target, or with a bad bid', function () {
        $hs = rtable([1 => ['crushing-blow'], 2 => []]);
        $hs->players[2]->hex = new Hex(2, 0);
        $hs->playCard(1, 1, new CardTarget(player: 2));
        expect(fn () => $hs->contest(2, 1))->toThrow(RuleViolation::class, 'cannot contest');

        $m = rtable([1 => ['energy-strike'], 2 => []], players: 3);
        $m->players[2]->hex = $m->players[1]->hex->neighbor(3);
        $m->playCard(1, 1, new CardTarget(player: 2));
        expect(fn () => $m->contest(3, 1))->toThrow(RuleViolation::class, 'not your turn to respond')
            ->and(fn () => $m->contest(2, 0))->toThrow(RuleViolation::class, 'at least 1')
            ->and(fn () => $m->contest(2, 99))->toThrow(RuleViolation::class, 'Energy')
            ->and($m->stage())->toBe('respond');
    });

    it('can only be contested when a window is open', function () {
        $m = rtable([1 => ['energy-strike'], 2 => []]);
        expect(fn () => $m->contest(2, 1))->toThrow(RuleViolation::class, 'nothing to respond to');
    });
});

it('draws a card and more damage for an Orbital Strike win', function () {
    $m = rtable([1 => ['orbital-strike'], 2 => []]);
    $m->players[2]->hex = new Hex(0, 0);
    $m->players[1]->energy = 8;
    $m->playCard(1, 1, new CardTarget(player: 2));
    $m->passReaction(2);
    $before = count($m->players[1]->deck->hand);
    $events = $m->concede(2);
    expect($m->players[2]->health)->toBe(8)                 // 4 + 2
        ->and(count($m->players[1]->deck->hand))->toBe($before + 1)
        ->and(rtypes($events))->toContain('cards_drawn');
});

it('gives up for a player who runs out of time', function () {
    $m = intoStruggle('crushing-blow');
    $events = $m->forcePass();
    expect(rtypes($events))->toBe(['reaction_timed_out', 'struggle_conceded', 'struggle_resolved', 'damage_dealt'])
        ->and($m->pending)->toBeNull()->and($m->players[2]->health)->toBe(6);
});

it('survives being saved and reloaded in the middle of a struggle', function () {
    $m = intoStruggle('crushing-blow');
    $m->bid(2, 2);
    $copy = GameMatch::fromArray(json_decode(json_encode($m->toArray()), true), CardRegistry::default());
    expect($copy->stage())->toBe('struggle')->and($copy->reactionResponder())->toBe(1)->and($copy->standingBid())->toBe(2);
    $copy->bid(1, 3);
    $copy->concede(2);
    expect($copy->players[2]->health)->toBe(6)->and($copy->players[1]->energy)->toBe(2);
});

it('validates struggle data when cards load', function (array $override, string $why) {
    $base = ['id' => 'c', 'name' => 'C', 'type' => 'action', 'cost' => 1, 'target' => 'enemy', 'contest' => 'contestable',
        'effects' => [['type' => 'damage', 'amount' => 1]],
        'struggle' => ['attacker_wins' => [['type' => 'extra_damage', 'amount' => 1]], 'defender_wins' => [['type' => 'cancel']]]];
    expect(fn () => new CardRegistry([array_merge($base, $override)], []))->toThrow(InvalidArgumentException::class, $why);
})->with([
    'contestable with no struggle' => [['struggle' => null], "needs a 'struggle'"],
    'uncontested with a struggle' => [['contest' => 'uncontested'], 'uncontested card cannot'],
    'not aimed at an enemy' => [['target' => 'self', 'effects' => [['type' => 'draw', 'amount' => 1]]], 'aimed at an enemy'],
    'missing a side' => [['struggle' => ['attacker_wins' => []]], "'defender_wins'"],
    'unknown prize' => [['struggle' => ['attacker_wins' => [['type' => 'explode', 'amount' => 1]], 'defender_wins' => []]], 'unknown struggle prize'],
    'prize without amount' => [['struggle' => ['attacker_wins' => [['type' => 'extra_damage']], 'defender_wins' => []]], 'amount'],
]);

it('lets a bid be paid with pitched cards, which are lost whatever happens', function () {
    $m = intoStruggle('crushing-blow', ['energy-strike', 'energy-strike', 'energy-strike'], e1: 12, e2: 4);
    expect($m->registry->card('energy-strike')->pitch)->toBe(1)->and($m->bidCeiling(2))->toBe(4 + 2);   // Energy plus the best two cards
    expect(fn () => $m->bid(2, 7, [1, 2]))->toThrow(RuleViolation::class, 'Not enough')
        ->and(fn () => $m->bid(2, 2, [1, 2, 3]))->toThrow(RuleViolation::class, 'At most 2');
    $m->bid(2, 2);
    $m->bid(1, 3);
    $events = $m->bid(2, 5, [1, 2]);   // 5 = 2 from the cards + 3 Energy
    expect($m->players[2]->deck->inHand(1))->toBeFalse()->and($m->players[2]->deck->inHand(3))->toBeTrue()
        ->and(rtypes($events))->toContain('card_pitched')->and($m->pending['struggle']['d_credit'])->toBe(2)
        ->and($m->bidCeiling(2))->toBe(4 + 2);   // no more cards may be pitched
    $m->concede(1);
    expect($m->players[2]->energy)->toBe(1);   // paid 3 Energy, the cards paid the rest
});

it('concedes for you when even your cards cannot cover a raise', function () {
    $m = intoStruggle('crushing-blow', ['energy-strike'], e1: 8, e2: 1);
    $m->bid(2, 1);
    $m->bid(1, 2 + $m->registry->card('energy-strike')->pitch + 1);   // beyond Energy 1 plus the one card
    expect($m->pending)->toBeNull();
});
