<?php

use App\Game\Cards\CardRegistry;
use App\Game\Cards\CardTarget;
use App\Game\Cards\Deck;
use App\Game\Engine\GameMatch;
use App\Game\Engine\RuleViolation;
use App\Game\Hex\Hex;
use App\Game\Rules\RuleSet;
use Random\Engine\Mt19937;
use Random\Randomizer;

/** Player 1 in the Play phase with $hand, player 2 with $theirs; both Shades, 2 hexes apart unless moved. */
function coachTable(array $hand = [], array $theirs = [], int $gap = 2): GameMatch
{
    $r = CardRegistry::default();
    $deck = fn (array $h) => Deck::fromDefinitions([...$h, ...array_fill(0, 20, 'plan-ahead')]);
    [$m] = GameMatch::start(RuleSet::default(['startingHand' => 0, 'terrain' => false]), [1, 2], [1 => $r->championStats('shade'), 2 => $r->championStats('revenant')], [1 => $deck($hand), 2 => $deck($theirs)], $r, new Randomizer(new Mt19937(1)));
    foreach ([1 => $hand, 2 => $theirs] as $id => $h) {
        $d = $m->players[$id]->deck;
        $d->hand = $h ? range(1, count($h)) : [];
        $d->draw = array_values(array_diff(array_keys($d->cards), $d->hand));
    }
    $m->gainEnergy(1, 10);
    $m->gainEnergy(2, 10);
    $m->players[1]->hex = new Hex(0, 0);
    $m->players[2]->hex = new Hex($gap, 0);
    $m->endMovePhase(1);

    return $m;
}

function coachSettle(GameMatch $m): void
{
    for ($i = 0; $m->pending !== null && $i < 8; $i++) {
        $m->stage() === 'struggle' ? $m->concede($m->reactionResponder()) : $m->passReaction($m->reactionResponder());
    }
}

// ---- Ghost Operator

it('Cloak: enemies cannot target you from more than 1 hex away until your next turn', function () {
    $m = coachTable(['cloak'], ['energy-strike']);
    $m->playCard(1, 1);
    expect($m->players[1]->cloaked)->toBeTrue();
    $m->endTurn(1);
    $m->endMovePhase(2);
    expect(fn () => $m->playCard(2, 1, new CardTarget(1)))->toThrow(RuleViolation::class, 'cloaked');
    $m->players[2]->hex = new Hex(1, 0);
    $m->playCard(2, 1, new CardTarget(1));   // next to it: allowed
    coachSettle($m);
    expect($m->players[1]->health)->toBeLessThan($m->players[1]->stats->health);
    $m->endTurn(2);
    expect($m->players[1]->cloaked)->toBeFalse();   // gone when its own turn begins
});

it('Shadow Strike hits for 5 while cloaked, 2 otherwise, and ends the cloak', function () {
    $m = coachTable(['cloak', 'shadow-strike'], [], 1);
    $hp = $m->players[2]->health;
    $m->playCard(1, 1);
    $m->playCard(1, 2, new CardTarget(2));
    coachSettle($m);
    expect($hp - $m->players[2]->health)->toBe(5 - $m->armorOf(2))->and($m->players[1]->cloaked)->toBeFalse();
});

it('covert cards are played face down in the log', function () {
    $m = coachTable(['quiet-reload']);
    $events = $m->playCard(1, 1);
    expect($events[0]->type)->toBe('card_played')->and($events[0]->data['card'])->toBeNull();
});

it('Static Veil hides your hand size and discard pile from the other seats', function () {
    $m = coachTable(['static-veil']);
    $m->playCard(1, 1);
    expect($m->players[1]->veiled)->toBeTrue();
    $m->endTurn(1);
    expect($m->players[1]->veiled)->toBeTrue();   // until ITS next turn
});

it('Targeted Jamming reveals the hand and discards its most expensive card', function () {
    $m = coachTable(['targeted-jamming'], ['plan-ahead', 'crushing-blow', 'brace']);
    $events = $m->playCard(1, 1, new CardTarget(2));
    coachSettle($m);
    expect($m->players[1]->spy)->toBe([2])->and(collect($m->players[2]->deck->discard)->map(fn ($i) => $m->players[2]->deck->definitionId($i))->all())->toContain('crushing-blow');
});

// ---- Celebrity General

it('renown is gained by Grandstand and Autograph, capped at 6, and Grand Finale spends it for damage', function () {
    $m = coachTable(['grandstand', 'autograph', 'grand-finale'], [], 1);
    $m->playCard(1, 1);
    $m->playCard(1, 2);
    expect($m->players[1]->renown)->toBe(3);
    $hp = $m->players[2]->health;
    $m->playCard(1, 3, new CardTarget(2));
    coachSettle($m);
    expect($hp - $m->players[2]->health)->toBe(max(0, 6 - $m->armorOf(2)))->and($m->players[1]->renown)->toBe(0);
});

it('Standing Ovation draws more the more renown you have, and keeps the renown', function () {
    $m = coachTable(['standing-ovation']);
    $m->players[1]->renown = 3;
    $before = count($m->players[1]->deck->hand);
    $m->playCard(1, 1);
    expect(count($m->players[1]->deck->hand) - $before)->toBe(-1 + 1 + 3)->and($m->players[1]->renown)->toBe(3);
});

it('Heckle makes the enemy draw fewer cards next turn, and only that turn', function () {
    $m = coachTable(['heckle']);
    $m->playCard(1, 1, new CardTarget(2));
    coachSettle($m);
    expect($m->players[2]->handCut)->toBe(1)->and($m->players[1]->renown)->toBe(1);
    $m->players[2]->turnsTaken = 1;   // not its first turn: it draws
    $m->endTurn(1);
    expect($m->players[2]->handCut)->toBe(0)->and(count($m->players[2]->deck->hand))->toBe($m->maxHandSize(2) - 1);
});

it('Public Challenge: renown is kept even if the target wins the struggle, but the damage is not', function () {
    $m = coachTable(['public-challenge'], [], 1);
    $hp = $m->players[2]->health;
    $m->playCard(1, 1, new CardTarget(2));
    $m->contest(2, 1);
    $m->concede($m->reactionResponder());   // the Celebrity gives up the struggle
    expect($m->players[2]->health)->toBe($hp)->and($m->players[1]->renown)->toBe(1);
});

// ---- Machine Oracle

it('a forecast pays out when it comes true, and only then', function () {
    $m = coachTable(['forecast-strike'], ['energy-strike'], 1);
    $m->playCard(1, 1);
    expect($m->players[1]->forecast['kind'])->toBe('attack');
    $m->endTurn(1);
    $m->endMovePhase(2);
    $before = count($m->players[1]->deck->hand);
    $m->playCard(2, 1, new CardTarget(1));
    coachSettle($m);
    $events = $m->endTurn(2);
    $resolved = collect($events)->firstWhere('type', 'forecast_resolved');
    expect($resolved->data['hit'])->toBeTrue()->and($m->players[1]->forecast)->toBeNull()->and(count($m->players[1]->deck->hand))->toBeGreaterThan($before);
});

it('a forecast that misses pays nothing', function () {
    $m = coachTable(['forecast-strike'], [], 1);
    $m->playCard(1, 1);
    $m->endTurn(1);
    $m->endMovePhase(2);
    $events = $m->endTurn(2);
    expect(collect($events)->firstWhere('type', 'forecast_resolved')->data['hit'])->toBeFalse();
});

it('Forecast: Rush pays damage when the enemy moves 3 or more hexes', function () {
    $m = coachTable(['forecast-rush'], [], 3);
    $m->playCard(1, 1);
    $m->endTurn(1);
    $hp = $m->players[1]->health;
    $m->move(2, [new Hex(2, 0), new Hex(1, 0), new Hex(1, 1)]);
    $theirs = $m->players[2]->health;
    $m->endMovePhase(2);
    $m->endTurn(2);
    expect($m->players[2]->health)->toBe($theirs - 2);
});

it('Divination puts the top card of your draw pile on the bottom', function () {
    $m = coachTable(['divination']);
    $top = $m->players[1]->deck->draw[0];
    $m->playCard(1, 1);
    expect($m->players[1]->deck->draw[0])->not->toBe($top)->and(end($m->players[1]->deck->draw))->toBe($top);
});

it('Probability Wave draws 3 with a forecast waiting, 1 without', function () {
    $m = coachTable(['probability-wave']);
    $before = count($m->players[1]->deck->hand);
    $m->playCard(1, 1);
    expect(count($m->players[1]->deck->hand) - $before)->toBe(0);
    $m = coachTable(['probability-wave']);
    $m->players[1]->forecast = ['kind' => 'attack', 'draw' => 0, 'heal' => 0, 'damage' => 0];
    $before = count($m->players[1]->deck->hand);
    $m->playCard(1, 1);
    expect(count($m->players[1]->deck->hand) - $before)->toBe(2);
});

// ---- Saboteur

it('Hoard Tax takes more from a full hand', function () {
    $m = coachTable(['hoard-tax'], array_fill(0, 6, 'plan-ahead'));
    $m->playCard(1, 1, new CardTarget(2));
    coachSettle($m);
    expect(count($m->players[2]->deck->discard))->toBe(3);   // 1, plus 1 per 2 in hand (max 2)
});

// ---- survives a save and reload
it('forecasts, renown, cloak and veil survive a save and reload', function () {
    $m = coachTable(['cloak']);
    $m->players[1]->cloaked = true;
    $m->players[1]->veiled = true;
    $m->players[1]->renown = 4;
    $m->players[2]->handCut = 1;
    $m->players[1]->forecast = ['kind' => 'rush', 'draw' => 1, 'heal' => 0, 'damage' => 2];
    $m->turn = ['cards' => 2, 'attacks' => 1];
    $copy = GameMatch::fromArray(json_decode(json_encode($m->toArray()), true), CardRegistry::default());
    expect($copy->players[1]->cloaked)->toBeTrue()->and($copy->players[1]->veiled)->toBeTrue()->and($copy->players[1]->renown)->toBe(4)
        ->and($copy->players[2]->handCut)->toBe(1)->and($copy->players[1]->forecast['kind'])->toBe('rush')->and($copy->turn['cards'])->toBe(2);
});
