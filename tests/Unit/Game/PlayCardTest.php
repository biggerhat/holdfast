<?php

use App\Game\Cards\CardRegistry;
use App\Game\Cards\CardTarget;
use App\Game\Cards\Deck;
use App\Game\Engine\ChampionStats;
use App\Game\Engine\GameMatch;
use App\Game\Engine\Phase;
use App\Game\Engine\RuleViolation;
use App\Game\Hex\Hex;
use App\Game\Rules\RuleSet;
use Random\Engine\Mt19937;
use Random\Randomizer;

/** Let every affected player decline to respond, so a played card resolves. */
function settle(GameMatch $m): array
{
    $events = [];
    while (($who = $m->reactionResponder()) !== null) {
        // answer a window by passing, and a Power Struggle by giving it up
        array_push($events, ...($m->stage() === 'struggle' ? $m->concede($who) : $m->passReaction($who)));
    }

    return $events;
}

/**
 * A duel where each player's hand is exactly the named cards (in order) and the draw pile is filler.
 * Player 1 starts in the Play phase with 8 Energy, standing at 3,0; player 2 at -3,0.
 */
function table(array $hand1 = [], array $hand2 = [], array $rules = [], ?ChampionStats $stats1 = null): GameMatch
{
    $registry = CardRegistry::default();
    $mk = fn (array $hand) => Deck::fromDefinitions([...$hand, ...array_fill(0, 20, 'energy-strike')]);
    [$m] = GameMatch::start(
        RuleSet::default(['startingHand' => 0, 'freeMovement' => false, 'terrain' => false, ...$rules]),
        [1, 2],
        [1 => $stats1 ?? ChampionStats::vanguard()],
        [1 => $mk($hand1), 2 => $mk($hand2)],
        $registry,
        new Randomizer(new Mt19937(1)),
    );
    // put the hand cards in hand without shuffling luck
    foreach ([1 => $hand1, 2 => $hand2] as $id => $hand) {
        $deck = $m->players[$id]->deck;
        $deck->draw = array_values(array_diff(array_keys($deck->cards), range(1, count($hand))));
        $deck->hand = $hand === [] ? [] : range(1, count($hand));
    }
    $m->gainEnergy(1, 10);
    $m->endMovePhase(1);

    return $m;
}

it('draws the starting hand at setup, then draws back up to the max hand size each turn after the first', function () {
    $r = CardRegistry::default();
    [$m, $events] = GameMatch::start(RuleSet::default(), [1, 2], [], [
        1 => $r->buildDeck('warden', 'commander', 'ironclad-industries'),
        2 => $r->buildDeck('warden', 'commander', 'ironclad-industries'),
    ], $r, new Randomizer(new Mt19937(3)));
    expect($m->players[1]->deck->hand)->toHaveCount(5)->and($m->players[2]->deck->hand)->toHaveCount(5);
    $m->endTurn(1);
    expect($m->players[2]->deck->hand)->toHaveCount(5); // first turn: no draw
    // player 1 spends three cards, so their next turn draws exactly three
    foreach (array_slice($m->players[1]->deck->hand, 0, 3) as $i) {
        $m->players[1]->deck->discardFromHand($i);
    }
    $m->endTurn(2);
    expect($m->players[1]->deck->hand)->toHaveCount(5);
});

it('tells only the drawing player which cards they drew', function () {
    $r = CardRegistry::default();
    [, $events] = GameMatch::start(RuleSet::default(), [1, 2], [], [1 => $r->buildDeck('warden', 'commander', 'ironclad-industries')], $r);
    $private = array_filter($events, fn ($e) => $e->type === 'cards_received');
    $public = array_filter($events, fn ($e) => $e->type === 'cards_drawn');
    expect($private)->not->toBeEmpty();
    foreach ($private as $e) {
        expect($e->isPublic())->toBeFalse()->and($e->only)->toBe($e->data['player']);
    }
    foreach ($public as $e) {
        expect($e->isPublic())->toBeTrue()->and($e->data)->not->toHaveKey('cards');
    }
});

it('plays an attack: pays Energy, deals damage, discards the card', function () {
    $m = table(['energy-strike']);
    $m->players[2]->hex = new Hex(2, 0); // adjacent
    $before = $m->players[1]->energy;
    $events = [...$m->playCard(1, 1, new CardTarget(player: 2)), ...settle($m)];
    expect($m->players[2]->health)->toBe(11)->and($m->players[1]->energy)->toBe($before - 1)
        ->and($m->players[1]->deck->discard)->toBe([1])->and($m->players[1]->deck->hand)->toBe([])
        ->and(array_map(fn ($e) => $e->type, $events))->toBe(['card_played', 'reaction_window_opened', 'reaction_passed', 'damage_dealt']);
});

it('rejects an out-of-range target without spending anything', function () {
    $m = table(['energy-strike']);
    $e = $m->players[1]->energy;
    expect(fn () => $m->playCard(1, 1, new CardTarget(player: 2)))->toThrow(RuleViolation::class, 'out of range')
        ->and($m->players[1]->energy)->toBe($e)->and($m->players[1]->deck->hand)->toBe([1])->and($m->players[2]->health)->toBe(14);
});

it('uses the card range over the Champion range', function () {
    $m = table(['orbital-strike']);
    $m->players[2]->hex = new Hex(0, 0); // distance 3
    $m->playCard(1, 1, new CardTarget(player: 2));
    settle($m);
    expect($m->players[2]->health)->toBe(8); // 4 damage + 2 for winning the struggle it started (the target gave up)
});

it('rejects bad plays', function (string $card, ?CardTarget $t, string $why, int $energy = 8) {
    $m = table([$card]);
    $m->players[1]->energy = $energy;
    $m->players[2]->hex = new Hex(2, 0);
    expect(fn () => $m->playCard(1, 1, $t))->toThrow(RuleViolation::class, $why);
})->with([
    'not enough energy' => ['crushing-blow', new CardTarget(player: 2), 'Energy', 2],
    'no target' => ['energy-strike', null, 'Choose an enemy'],
    'targets self' => ['energy-strike', new CardTarget(player: 1), 'Choose an enemy'],
    'reaction on own turn' => ['brace', null, 'Reactions'],
    'off-board tile' => ['seize-ground', new CardTarget(hex: new Hex(9, 9)), 'on the board'],
    'tile too far' => ['seize-ground', new CardTarget(hex: new Hex(0, 0)), 'out of range'],
]);

it('rejects a card that is not in hand, the wrong phase, and another player', function () {
    $m = table(['energy-strike'], ['energy-strike']);
    expect(fn () => $m->playCard(1, 99))->toThrow(RuleViolation::class, 'not in your hand')
        ->and(fn () => $m->playCard(2, 1, new CardTarget(player: 1)))->toThrow(RuleViolation::class, 'not your turn');
    [$fresh] = GameMatch::start(RuleSet::default(['freeMovement' => false]), [1, 2], [], [], CardRegistry::default());
    expect($fresh->phase)->toBe(Phase::Move)->and(fn () => $fresh->playCard(1, 1))->toThrow(RuleViolation::class, 'move phase');
});

it('claims, neutralises and flips tiles through cards', function () {
    $m = table(['seize-ground', 'cut-them-off', 'take-back']);
    $m->board->claim(new Hex(2, 0), 2);
    $m->board->claim(new Hex(1, 0), 2);
    $m->playCard(1, 1, new CardTarget(hex: new Hex(1, 0)));             // Seize Ground
    expect($m->board->ownerOf(new Hex(1, 0)))->toBe(1);
    $m->playCard(1, 2, new CardTarget(hex: new Hex(2, 0)));             // Cut Them Off
    expect($m->board->ownerOf(new Hex(2, 0)))->toBeNull();
    $m->board->claim(new Hex(2, 0), 2);
    $m->board->claim(new Hex(3, -1), 2);
    $m->board->claim(new Hex(2, 1), 2);
    $m->playCard(1, 3);                                                  // Take Back, around self at 3,0
    expect($m->board->ownerOf(new Hex(2, 0)))->toBe(1)->and($m->board->ownerOf(new Hex(3, -1)))->toBe(1)->and($m->board->ownerOf(new Hex(2, 1)))->toBe(1);
});

it('will not claim an unclaimable tile, and spends nothing trying', function () {
    $m = table(['seize-ground']);
    $m->board->makeUnclaimable(new Hex(2, 0));
    $e = $m->players[1]->energy;
    expect(fn () => $m->playCard(1, 1, new CardTarget(hex: new Hex(2, 0))))->toThrow(RuleViolation::class, 'cannot be claimed')
        ->and($m->players[1]->energy)->toBe($e)->and($m->players[1]->deck->hand)->toBe([1]);
});

it('lets extra movement from a card be used in the Play phase, but not unspent base Speed', function () {
    $m = table(['forced-march']);          // table() has already ended the Move phase with Speed 2 unspent
    expect(fn () => $m->move(1, [new Hex(2, 0)]))->toThrow(RuleViolation::class, 'play phase');
    $m->playCard(1, 1);                    // +2 movement
    expect($m->remainingMovement(1))->toBe(2);
    $m->move(1, [new Hex(2, 0), new Hex(1, 0)]);
    expect($m->players[1]->hex->key())->toBe('1,0')->and($m->board->ownerOf(new Hex(1, 0)))->toBe(1)
        ->and(fn () => $m->move(1, [new Hex(0, 0)]))->toThrow(RuleViolation::class, 'further');
});

it('does not let a card give a returning Champion movement', function () {
    $m = table(['forced-march']);
    $m->players[1]->skipMoveThisTurn = true;
    $m->playCard(1, 1);
    expect(fn () => $m->move(1, [new Hex(2, 0)]))->toThrow(RuleViolation::class, 'cannot move');
});

it('draws, gains Energy and heals, capped', function () {
    $m = table(['plan-ahead', 'requisition', 'ration-pack']);
    $m->players[1]->energy = 8;
    $m->players[1]->deck->draw = [20, 21, 22];
    $m->players[1]->health = 12;
    $m->playCard(1, 1);
    expect($m->players[1]->deck->hand)->toHaveCount(4);
    $m->players[1]->energy = 3;
    $m->playCard(1, 2);
    expect($m->players[1]->energy)->toBe(4);           // 3 - 1 + 2
    $m->playCard(1, 3);
    expect($m->players[1]->health)->toBe(14);          // 12 + 3 capped at 14
});

it('hits every adjacent enemy with Shockwave and defeats through the normal rule', function () {
    [$m] = GameMatch::start(RuleSet::default(['startingHand' => 0]), [1, 2, 3], [], [1 => Deck::fromDefinitions(['shockwave'])], CardRegistry::default());
    $m->players[1]->deck->hand = [1];
    $m->players[1]->deck->draw = [];
    $m->endMovePhase(1);
    $m->gainEnergy(1, 4);
    $m->players[2]->hex = $m->players[1]->hex->neighbor(3)->neighbor(3)->neighbor(3); // three hexes away: not adjacent
    $m->players[3]->hex = $m->players[1]->hex->neighbor(3);                          // adjacent
    $m->players[3]->health = 1;
    $m->playCard(1, 1);
    settle($m);
    // defeated, not eliminated: player 3 still owns its start tile, so it respawns next turn
    expect($m->players[3]->isAlive())->toBeFalse()->and($m->players[3]->isDefeated())->toBeTrue()->and($m->players[3]->eliminated)->toBeFalse()
        ->and($m->players[2]->health)->toBe(14);
});

it('reports reachable hexes without moving anyone', function () {
    [$m] = GameMatch::start(RuleSet::default(['terrain' => false, 'freeMovement' => false]), [1, 2]);
    $reach = array_map(fn ($h) => $h->key(), $m->reachableHexes(1));
    expect($reach)->toContain('2,0')->not->toContain('3,0')->and(count($reach))->toBeGreaterThan(5)
        ->and($m->reachableHexes(2))->toBe([]) // not their turn
        ->and($m->players[1]->hex->key())->toBe('3,0');
    $m->endMovePhase(1);
    expect($m->reachableHexes(1))->toBe([]);
});

it('reports what each card can do right now', function () {
    $m = table(['energy-strike', 'seize-ground', 'brace', 'crushing-blow']);
    $m->players[2]->hex = new Hex(2, 0);
    expect($m->cardOptions(1, 1))->toMatchArray(['playable' => true, 'players' => [2]])
        ->and($m->cardOptions(1, 2)['hexes'])->toContain('2,0', '1,0')->not->toContain('0,0')
        ->and($m->cardOptions(1, 3)['playable'])->toBeFalse()
        ->and($m->cardOptions(1, 3)['reason'])->toContain('Reaction');
    $m->players[1]->energy = 1;
    expect($m->cardOptions(1, 4)['reason'])->toBe('Not enough Energy.');
    $m->players[2]->hex = new Hex(-3, 0);
    expect($m->cardOptions(1, 1)['reason'])->toBe('No enemy in range.')
        ->and($m->cardOptions(2, 1)['reason'])->toBe('Not in your hand.');
});

it('plays the Commander and Free Port cards', function () {
    $m = rtable([1 => ['rally', 'futures-contract']]);
    $energy = $m->players[1]->energy;
    $m->playCard(1, 2);
    expect($m->players[1]->energy)->toBe(min(6, $energy - 1 + 2));
    $m->endTurn(1);
    $m->endTurn(2);
    $m->endMovePhase(1);
    $hand = count($m->players[1]->deck->hand);
    $events = $m->playCard(1, 1);
    expect($m->remainingMovement(1))->toBe(1)->and(count($m->players[1]->deck->hand))->toBe($hand - 1 + 1);
});
