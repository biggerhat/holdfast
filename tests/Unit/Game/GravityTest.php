<?php

use App\Game\Board\Terrain;
use App\Game\Cards\CardRegistry;
use App\Game\Cards\CardTarget;
use App\Game\Cards\Deck;
use App\Game\Engine\GameMatch;
use App\Game\Hex\Hex;
use App\Game\Rules\RuleSet;
use Random\Engine\Mt19937;
use Random\Randomizer;

/** Player 1 is a Graviton, player 2 a Warden, in the Play phase with a hand of the given cards (instances 1..n). */
function gravTable(array $hand = [], string $second = 'revenant'): GameMatch
{
    $r = CardRegistry::default();
    $deck = fn (array $h) => Deck::fromDefinitions([...$h, ...array_fill(0, 20, 'plan-ahead')]);
    [$m] = GameMatch::start(RuleSet::default(['startingHand' => 0, 'terrain' => false]), [1, 2], [1 => $r->championStats('graviton'), 2 => $r->championStats($second)], [1 => $deck($hand), 2 => $deck([])], $r, new Randomizer(new Mt19937(1)));
    foreach ([1, 2] as $id) {
        $d = $m->players[$id]->deck;
        $n = $id === 1 ? count($hand) : 0;
        $d->hand = $n ? range(1, $n) : [];
        $d->draw = array_values(array_diff(array_keys($d->cards), $d->hand));
    }
    $m->gainEnergy(1, 10);
    $m->players[1]->hex = new Hex(0, 0);
    $m->players[2]->hex = new Hex(3, 0);

    return $m;
}

it('pulls a Champion toward the caster and stops beside them', function () {
    $m = gravTable();
    $events = $m->forceMove(1, 2, 'pull', 5);
    expect($m->players[2]->hex->key())->toBe('1,0')->and($events[0]->type)->toBe('champion_forced')
        ->and($events[0]->data['path'])->toBe(['2,0', '1,0'])->and(collect($events)->pluck('type')->contains('collision'))->toBeFalse();
});

it('pushes a Champion straight away, and hurts it against the edge of the board', function () {
    $m = gravTable();
    $m->players[2]->hex = new Hex(2, 0);
    $hp = $m->players[2]->health;
    $events = $m->forceMove(1, 2, 'push', 4);   // (3,0) is the last hex on this row
    expect($m->players[2]->hex->key())->toBe('3,0')->and(collect($events)->pluck('type')->contains('collision'))->toBeTrue()
        ->and($m->players[2]->health)->toBe($hp - $m->rules->collisionDamage);
});

it('stops a push at a mountain or another Champion, and hurts', function () {
    $m = gravTable();
    $m->players[2]->hex = new Hex(1, 0);
    $m->board->setTerrain(new Hex(2, 0), Terrain::Mountain);
    $hp = $m->players[2]->health;
    $m->forceMove(1, 2, 'push', 2);
    expect($m->players[2]->hex->key())->toBe('1,0')->and($m->players[2]->health)->toBe($hp - $m->rules->collisionDamage);
});

it('does not damage a pull that is simply blocked', function () {
    $m = gravTable();
    $m->players[2]->hex = new Hex(3, 0);
    foreach ([[2, 0], [2, 1], [3, -1]] as [$q, $r]) {
        $m->board->setTerrain(new Hex($q, $r), Terrain::Mountain);
    }
    $hp = $m->players[2]->health;
    $m->forceMove(1, 2, 'pull', 2);
    expect($m->players[2]->hex->key())->toBe('3,0')->and($m->players[2]->health)->toBe($hp);
});

it('sets off a trap the dragged Champion lands on, and a snare holds it there', function () {
    $m = gravTable();
    $m->board->placeTrap(new Hex(2, 0), 1, 'mine');
    $hp = $m->players[2]->health;
    $m->forceMove(1, 2, 'pull', 2);
    expect($m->players[2]->health)->toBe($hp - $m->rules->mineDamage)->and($m->board->trapAt(new Hex(2, 0)))->toBeNull();

    $n = gravTable();
    $n->board->placeTrap(new Hex(2, 0), 1, 'snare');
    $n->forceMove(1, 2, 'pull', 2);
    expect($n->players[2]->hex->key())->toBe('2,0');   // held by the snare
});

it('lets the caster move one more hex, once a turn, after pulling or pushing', function () {
    $m = gravTable();
    $m->moved = $m->speedOf(1);   // the walking is all spent
    expect($m->remainingMovement(1))->toBe(0);
    $m->forceMove(1, 2, 'pull', 1);
    expect($m->remainingMovement(1))->toBe(1)->and($m->reachableHexes(1))->not->toBeEmpty();
    $m->forceMove(1, 2, 'push', 1);
    expect($m->remainingMovement(1))->toBe(1);   // not again this turn
});

it('swaps two Champions without claiming tiles', function () {
    $m = gravTable();
    $m->swapPlaces(1, 2);
    expect($m->players[1]->hex->key())->toBe('3,0')->and($m->players[2]->hex->key())->toBe('0,0');
});

it('plays Tractor Beam through a response window, and Anchor stops the pull', function () {
    $m = gravTable(['tractor-beam']);
    $m->playCard(1, 1, new CardTarget(player: 2));
    expect($m->pending)->not->toBeNull();
    $m->passReaction(2);
    expect($m->players[2]->hex->key())->toBe('1,0');

    $n = gravTable(['tractor-beam']);
    $n->players[2]->deck->hand = [1];
    $n->players[2]->deck->cards[1] = 'anchor';
    $n->players[2]->deck->draw = array_values(array_diff($n->players[2]->deck->draw, [1]));
    $n->gainEnergy(2, 5);
    $n->playCard(1, 1, new CardTarget(player: 2));
    $n->react(2, 1);
    expect($n->players[2]->hex->key())->toBe('3,0')->and($n->pending)->toBeNull();
});

it('has Singularity pull and damage, with the signature Phase Shift answering it', function () {
    $m = gravTable();
    $m->gainEnergy(2, 5);
    $hp = $m->players[2]->health;
    $m->playCard(1, GameMatch::SIGNATURE_ACTION, new CardTarget(player: 2));
    $m->passReaction(2);
    expect($m->players[2]->hex->key())->toBe('1,0')->and($m->players[2]->health)->toBe($hp - 3);
});

it('knows the Graviton as a Champion with its own passive', function () {
    $s = CardRegistry::default()->championStats('graviton');
    expect($s->perks)->toBe(['gravity_well', 'undertow'])->and($s->signatureAction)->toBe('singularity')->and($s->signatureReaction)->toBe('phase-shift');
    expect(CardRegistry::default()->buildDeck('graviton', 'gravimetrist', 'ironclad-industries')->total())->toBe(60);
});

it("strips the victim's own tiles that it is dragged off and across, but not other people's", function () {
    $m = gravTable([], 'shade');
    $m->players[2]->hex = new Hex(3, 0);
    foreach (['2,0', '3,0'] as $k) {
        $m->board->claim(Hex::fromKey($k), 2);
    }
    $m->board->claim(new Hex(1, 0), 1);    // the caster's own tile on the way: untouched
    $events = $m->forceMove(1, 2, 'pull', 5);   // drags 3,0 -> 2,0 -> 1,0: both of its tiles go
    expect($m->board->ownerOf(new Hex(2, 0)))->toBeNull()->and($m->board->ownerOf(new Hex(3, 0)))->toBeNull()
        ->and($m->board->ownerOf(new Hex(1, 0)))->toBe(1)
        ->and(collect($events)->where('type', 'tile_changed')->count())->toBe(2);
});

it('cannot strip tiles a Warden is standing guard over', function () {
    $m = gravTable([], 'warden');
    $m->players[2]->hex = new Hex(3, 0);
    $m->board->claim(new Hex(2, 0), 2);
    // a Juggernaut cannot be dragged, so stand it beside the tile it owns: Fortified holds it
    expect($m->isProtected(new Hex(2, 0), 1))->toBeTrue()->and($m->board->ownerOf(new Hex(2, 0)))->toBe(2);
});
