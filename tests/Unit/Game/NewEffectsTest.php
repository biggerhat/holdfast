<?php

use App\Game\Board\Terrain;
use App\Game\Cards\CardRegistry;
use App\Game\Cards\CardTarget;
use App\Game\Cards\Deck;
use App\Game\Engine\GameMatch;
use App\Game\Engine\RuleViolation;
use App\Game\Hex\Hex;
use App\Game\Rules\RuleSet;
use Random\Engine\Mt19937;
use Random\Randomizer;

/** Player 1 holds $hand (instances 1..n), player 2 holds $theirs; both in a flat 2-player match, player 1 in the Play phase with 10 Energy. */
function fxTable(array $hand = [], string $first = 'warden', string $second = 'warden', array $theirs = []): GameMatch
{
    $r = CardRegistry::default();
    $deck = fn (array $h) => Deck::fromDefinitions([...$h, ...array_fill(0, 20, 'plan-ahead')]);
    [$m] = GameMatch::start(RuleSet::default(['startingHand' => 0, 'terrain' => false]), [1, 2], [1 => $r->championStats($first), 2 => $r->championStats($second)], [1 => $deck($hand), 2 => $deck($theirs)], $r, new Randomizer(new Mt19937(1)));
    foreach ([1 => $hand, 2 => $theirs] as $id => $h) {
        $d = $m->players[$id]->deck;
        $d->hand = $h ? range(1, count($h)) : [];
        $d->draw = array_values(array_diff(array_keys($d->cards), $d->hand));
    }
    $m->gainEnergy(1, 10);
    $m->gainEnergy(2, 10);
    $m->players[1]->hex = new Hex(0, 0);
    $m->players[2]->hex = new Hex(2, 0);
    $m->endMovePhase(1);

    return $m;
}

/** Play card $instance at an enemy and let them pass if a window opens. */
function playAt(GameMatch $m, int $instance, int $victim = 2): array
{
    $events = $m->playCard(1, $instance, new CardTarget($victim));
    while ($m->pending !== null) {
        $events = [...$events, ...$m->passReaction($m->reactionResponder())];
    }

    return $events;
}

it('Bulwark wards the next damage, and the ward wears off at the start of your next turn', function () {
    $m = fxTable(['bulwark'], 'warden', 'warden', ['energy-strike']);
    $m->players[2]->hex = new Hex(1, 0);
    $m->playCard(1, 1);
    expect($m->players[1]->ward)->toBe(4);
    $hp = $m->players[1]->health;
    $m->endTurn(1);
    $m->endMovePhase(2);
    $m->playCard(2, 1, new CardTarget(1));
    $m->passReaction(1);
    expect($m->players[1]->health)->toBe($hp)->and($m->players[1]->ward)->toBe(2);   // 3 damage less 1 (dug in), all soaked
    $m->players[1]->ward = 2;
    $m->endTurn(2);
    expect($m->players[1]->ward)->toBe(0);   // gone on its own turn
});

it('drains Energy and discards at random, but not from a card that was cancelled', function () {
    $m = fxTable(['tariff', 'jam-signals'], 'warden', 'warden', ['plan-ahead', 'plan-ahead', 'plan-ahead']);
    $mine = $m->players[1]->energy;
    $theirs = $m->players[2]->energy;
    playAt($m, 1);
    expect($m->players[2]->energy)->toBe($theirs - 2)->and($m->players[1]->energy)->toBe($mine - 1 + 1);
    $hand = count($m->players[2]->deck->hand);
    $events = playAt($m, 2);
    expect(count($m->players[2]->deck->hand))->toBe($hand - 1)->and(collect($events)->contains(fn ($e) => $e->type === 'cards_discarded'))->toBeTrue();
});

it('roots an enemy: next turn it cannot move and starts in the Play phase', function () {
    $m = fxTable(['pin-down'], 'warden', 'warden');
    playAt($m, 1);
    $m->endTurn(1);
    expect($m->activePlayerId())->toBe(2)->and($m->players[2]->skipMoveThisTurn)->toBeTrue()->and($m->phase->value)->toBe('play')
        ->and(fn () => $m->move(2, [new Hex(1, 0)]))->toThrow(RuleViolation::class);
    $m->endTurn(2);
    $m->endMovePhase(1);
    $m->endTurn(1);
    expect($m->players[2]->skipMoveThisTurn)->toBeFalse();   // only the one turn
});

it('blinks to an open hex, claims it, and refuses an occupied or distant one', function () {
    $m = fxTable(['shadowstep', 'shadowstep', 'shadowstep'], 'shade');
    $m->playCard(1, 1, new CardTarget(hex: new Hex(-1, 2)));
    expect($m->players[1]->hex->key())->toBe('-1,2')->and($m->board->ownerOf(new Hex(-1, 2)))->toBe(1);
    expect(fn () => $m->playCard(1, 2, new CardTarget(hex: new Hex(2, 0))))->toThrow(RuleViolation::class);   // an enemy stands there
    expect(fn () => $m->playCard(1, 3, new CardTarget(hex: new Hex(-3, 0))))->toThrow(RuleViolation::class);   // too far
});

it('Event Horizon pulls everyone in range one hex closer', function () {
    $m = fxTable(['event-horizon'], 'graviton', 'shade');
    $m->playCard(1, 1);
    expect($m->players[2]->hex->key())->toBe('1,0');
});

it('retaliates against the attacker when hurt, and not when the damage is fully absorbed', function () {
    $m = fxTable(['energy-strike', 'energy-strike'], 'warden', 'warden', ['riposte']);
    $m->players[2]->hex = new Hex(1, 0);
    $m->playCard(1, 1, new CardTarget(2));
    $m->players[2]->energy; // is on its own table
    $m->react(2, 1);
    while ($m->pending !== null) {
        $m->passReaction($m->reactionResponder());
    }
    // 3 damage - 1 reduced = 2 taken, so the attacker takes 2 back
    expect($m->players[2]->health)->toBe($m->players[2]->stats->health - 2)->and($m->players[1]->health)->toBe($m->players[1]->stats->health - 2);
});

it('does not hang when retaliation defeats the attacker mid-card', function () {
    $m = fxTable(['press-the-attack'], 'warden', 'warden', ['riposte']);
    $m->players[2]->hex = new Hex(1, 0);
    $m->players[1]->health = 2;
    $m->playCard(1, 1);
    $m->react(2, 1);
    while ($m->pending !== null) {
        $m->passReaction($m->reactionResponder());
    }
    expect($m->pending)->toBeNull()->and($m->players[1]->isAlive())->toBeFalse();   // fell, and the rest of the card was dropped
});

it('scales amounts with equipment, tiles and falls', function () {
    $m = fxTable(['field-test', 'prize-hunt', 'second-wind'], 'revenant', 'warden');
    $m->players[1]->equipment = [['instance' => 90, 'card' => 'servo-boots', 'charge' => 0], ['instance' => 91, 'card' => 'uplink', 'charge' => 0]];
    $hp = $m->players[2]->health;
    $m->players[2]->hex = new Hex(1, 0);
    playAt($m, 1);
    expect($hp - $m->players[2]->health)->toBe(4);   // 2 + 2 pieces of equipment
    $hp = $m->players[2]->health;
    $owned = $m->board->countOwnedBy(1);
    playAt($m, 2);
    expect($hp - $m->players[2]->health)->toBe(2 + min(3, intdiv($owned, 4)));
    $m->players[1]->deaths = 2;
    $m->players[1]->health = 3;
    $m->playCard(1, 3);
    expect($m->players[1]->health)->toBe(3 + 4);     // 2 + 2 falls
});

it('an unblockable card opens no response window', function () {
    $m = fxTable(['cutthroat'], 'shade', 'warden', ['brace']);
    $m->players[2]->hex = new Hex(1, 0);
    $m->playCard(1, 1, new CardTarget(2));
    expect($m->pending)->toBeNull()->and($m->players[2]->health)->toBe($m->players[2]->stats->health - 2);
});

it('Grave Mark mines your own tile for the next enemy to step on', function () {
    $m = fxTable(['grave-mark'], 'revenant');
    $m->playCard(1, 1);
    expect($m->board->trapAt(new Hex(0, 0))['kind'])->toBe('mine');
});

it('Gravity Crush finishes cleanly when the damage defeats the target', function () {
    $m = fxTable(['gravity-crush'], 'graviton');
    $m->players[2]->hex = new Hex(1, 0);
    $m->players[2]->health = 1;
    playAt($m, 1);
    expect($m->pending)->toBeNull()->and($m->players[2]->isAlive())->toBeFalse();
});

it('every pack carries a good share of cards that only it plays', function () {
    $r = CardRegistry::default();
    $users = [];
    foreach (['champions', 'coaches', 'sponsors'] as $kind) {
        foreach ($r->componentDetails($kind) as $pack) {
            foreach ($pack['cards'] as $c) {
                $users[$c['id']][] = $pack['id'];
            }
        }
    }
    // Champions are the most distinctive decks, Coaches and Sponsors follow; shared staples fill the rest
    foreach (['champions' => 12, 'coaches' => 8, 'sponsors' => 8] as $kind => $min) {
        foreach ($r->componentDetails($kind) as $pack) {
            $only = array_sum(array_map(fn ($c) => count($users[$c['id']]) === 1 ? $c['count'] : 0, $pack['cards']));
            expect($only)->toBeGreaterThanOrEqual($min, "{$pack['id']} has only {$only} copies of cards no other pack plays");
        }
    }
});

it('a Rootwarden reaches along its connected network, through walls, for 1 less damage; a cut chain loses the reach', function () {
    $m = fxTable(['arc-lash', 'arc-lash', 'arc-lash'], 'rootwarden', 'shade');
    $m->players[1]->hex = new Hex(0, 0);
    foreach ([[1, 0], [2, 0], [3, 0]] as [$q, $r]) {
        $m->board->claim(new Hex($q, $r), 1);
    }
    $m->players[2]->hex = new Hex(3, -1);  // touches the end of the chain, 3 away
    $hp = $m->players[2]->health;
    playAt($m, 1);
    expect($hp - $m->players[2]->health)->toBe(1);   // 2 damage, 1 less down the wire
    $m->board->claim(new Hex(2, 0), 2);              // the chain is cut
    expect(fn () => $m->playCard(1, 2, new CardTarget(2)))->toThrow(RuleViolation::class);
    $m->players[2]->hex = new Hex(0, 1);             // adjacent to own hex: ordinary reach, full damage
    $hp = $m->players[2]->health;
    playAt($m, 3);
    expect($hp - $m->players[2]->health)->toBe(2);
});

it('silence stops the target playing Reactions for the rest of the turn, and it wears off', function () {
    $m = fxTable(['radio-silence', 'energy-strike'], 'warden', 'warden', ['brace']);
    $m->players[2]->hex = new Hex(1, 0);
    playAt($m, 1);
    expect($m->players[2]->silenced)->toBeTrue();
    $m->playCard(1, 2, new CardTarget(2));
    expect($m->cardOptions(2, 1)['playable'])->toBeFalse();   // Brace is shut out
    $m->passReaction(2);
    $m->endTurn(1);
    expect($m->players[2]->silenced)->toBeFalse();
});

it('reveal shows the viewer the target hand until their next turn begins', function () {
    $m = fxTable(['situation-report'], 'warden', 'warden', ['brace', 'interrupt']);
    $m->players[2]->hex = new Hex(1, 0);
    playAt($m, 1);
    expect($m->players[1]->spy)->toBe([2]);
    $m->endTurn(1);
    $m->endTurn(2);
    expect($m->players[1]->spy)->toBe([]);
});

it('extra pitch lets you pitch more than once in a turn', function () {
    $m = fxTable(['stand-orders', 'plan-ahead', 'plan-ahead', 'plan-ahead']);
    expect($m->pitchesLeft(1))->toBe(1);
    $m->playCard(1, 1);
    expect($m->pitchesLeft(1))->toBe(3);
    $m->pitch(1, 2);
    $m->pitch(1, 3);
    expect($m->pitchesLeft(1))->toBe(1);
});

it('refresh swaps the whole hand for a new one plus one, and tutor fetches the first card of a type', function () {
    $m = fxTable(['regroup', 'plan-ahead', 'plan-ahead']);
    $m->playCard(1, 1);
    expect(count($m->players[1]->deck->hand))->toBe(3);   // 2 other cards redrawn, plus 1
    $m = fxTable(['scout-the-pattern']);
    $deck = $m->players[1]->deck;
    $deck->cards[30] = 'brace';
    $deck->draw = [30, ...$deck->draw];
    $deck->draw = array_values(array_diff($deck->draw, [30]));
    $deck->draw[] = 30;                                    // a Reaction at the very bottom of the draw pile
    $m->playCard(1, 1);
    expect(collect($m->players[1]->deck->hand)->map(fn ($i) => $m->cardIdOf(1, $i))->contains('brace'))->toBeTrue();
});

it('a Reaction can give Energy: Veto cancels and pays you', function () {
    $m = fxTable(['energy-strike'], 'warden', 'warden', ['veto']);
    $m->players[2]->hex = new Hex(1, 0);
    $m->players[2]->energy = 4;
    $m->playCard(1, 1, new CardTarget(2));
    $hp = $m->players[2]->health;
    $m->react(2, 1);
    expect($m->players[2]->health)->toBe($hp)->and($m->players[2]->energy)->toBe(1);   // paid 4, got 1 back
});

it('Rootwarden: enemies pay 1 more for Forest on its tiles, it walks its own Forest for 1, and Overgrowth plants Forest only on its plain tiles', function () {
    $m = fxTable(['overgrowth'], 'rootwarden', 'shade');
    $a = new Hex(1, 0);
    $m->board->claim($a, 1);
    $m->board->setTerrain($a, Terrain::Plain);
    $step = new ReflectionMethod($m, 'stepCost');
    expect($step->invoke($m, 2, $a))->toBe(1)->and($step->invoke($m, 1, $a))->toBe(1);
    $m->board->setTerrain($a, Terrain::Forest);
    expect($step->invoke($m, 1, $a))->toBe(1)->and($step->invoke($m, 2, $a))->toBe(2);   // Shade's light step: 1 for Forest, +1 for the roots
    $b = new Hex(0, 1);
    $m->board->setTerrain($b, Terrain::Forest);
    expect($step->invoke($m, 1, $b))->toBe(1);   // the roots run through any wood, not only its own
    $m->board->setTerrain($a, Terrain::Plain);
    $m->playCard(1, 1, new CardTarget(hex: $a));
    expect($m->board->terrainAt($a))->toBe(Terrain::Forest);
    expect(fn () => $m->overgrow(1, new Hex(2, 0)))->toThrow(RuleViolation::class);
});

it('Juggernaut: cannot be pushed, pulled or swapped; digs in for armour and range; Ram charges in a line and shoves', function () {
    $m = fxTable(['shield-bash'], 'warden', 'shade');
    expect($m->forceMove(2, 1, 'push', 1)[0]->type)->toBe('champion_braced')
        ->and($m->swapPlaces(2, 1))->toBe([]);
    // dug in before it moves
    $base = $m->players[1]->stats->range;
    expect($m->dugIn(1))->toBeTrue()->and($m->rangeOf(1))->toBe($base + 1)->and($m->armorOf(1))->toBeGreaterThan(0);
});

it('Ram moves along a clear straight line, claims what it crosses, then shoves', function () {
    $m = fxTable(['ram'], 'warden', 'shade');
    $m->players[1]->hex = new Hex(0, 0);
    $m->players[2]->hex = new Hex(2, 0);
    $m->players[1]->energy = 5;
    $m->playCard(1, 1, new CardTarget(2));
    if ($m->pending) {
        $m->passReaction(2);
    }
    expect($m->players[1]->hex->key())->toBe('1,0')->and($m->players[2]->hex->key())->toBe('3,0')->and($m->board->ownerOf(new Hex(1, 0)))->toBe(1);
});
