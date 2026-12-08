<?php

use App\Game\Cards\CardRegistry;
use App\Game\Cards\CardTarget;
use App\Game\Cards\Deck;
use App\Game\Engine\GameMatch;
use App\Game\Hex\Hex;
use App\Game\Rules\RuleSet;
use Random\Engine\Mt19937;
use Random\Randomizer;

/** Player 1 holds $hand (instances 1..n) and plays as $first; player 2 plays as $second. In the Play phase, 10 Energy each. */
function ghostTable(array $hand = [], string $first = 'revenant', string $second = 'warden', array $theirs = []): GameMatch
{
    $r = CardRegistry::default();
    $deck = fn (array $h) => Deck::fromDefinitions([...$h, ...array_fill(0, 20, 'plan-ahead')]);
    [$m] = GameMatch::start(RuleSet::default(['startingHand' => 0, 'terrain' => false, 'respawnNeedsTiles' => false]), [1, 2], [1 => $r->championStats($first), 2 => $r->championStats($second)], [1 => $deck($hand), 2 => $deck($theirs)], $r, new Randomizer(new Mt19937(1)));
    foreach ([1 => $hand, 2 => $theirs] as $id => $h) {
        $d = $m->players[$id]->deck;
        $d->hand = $h ? range(1, count($h)) : [];
        $d->draw = array_values(array_diff(array_keys($d->cards), $d->hand));
    }
    $m->gainEnergy(1, 10);
    $m->gainEnergy(2, 10);
    $m->players[1]->hex = new Hex(0, 0);
    $m->players[2]->hex = new Hex(1, 0);
    $m->endMovePhase(1);

    return $m;
}

it('leaves a hidden mine where the Revenant falls, and it hurts the next enemy to step there', function () {
    $m = ghostTable();
    $m->players[1]->health = 2;
    $events = $m->dealDamage(1, 5, 2);
    expect(collect($events)->contains(fn ($e) => $e->type === 'trap_placed' && $e->only === 1))->toBeTrue()
        ->and($m->board->trapAt(new Hex(0, 0))['owner'])->toBe(1);
    // she fell on her own turn, so it is the killer's turn now; stepping onto the tile sets off the mine
    $hp = $m->players[2]->health;
    $m->move(2, [new Hex(0, 0)]);
    expect($m->players[2]->health)->toBe($hp - $m->rules->mineDamage);
});

it('does not give other Champions an Afterimage', function () {
    $m = ghostTable([], 'warden', 'warden');
    $m->players[1]->health = 1;
    $events = $m->dealDamage(1, 3, 2);
    expect(collect($events)->pluck('type')->contains('trap_placed'))->toBeFalse()->and($m->board->trapAt(new Hex(0, 0)))->toBeNull();
});

it("scales Grudge with the Revenant's falls, capped at +3", function () {
    foreach ([0 => 2, 1 => 3, 2 => 4, 5 => 4] as $deaths => $dmg) {
        $m = ghostTable();
        $m->players[1]->deaths = $deaths;
        $before = $m->players[2]->health;
        $m->playCard(1, GameMatch::SIGNATURE_ACTION, new CardTarget(2));
        // a contestable card: let the target pass
        if ($m->pending !== null) {
            $m->passReaction(2);
        }
        expect($before - $m->players[2]->health)->toBe($dmg);
    }
});

it('lets Last Stand turn a killing blow into 1 Health, and only a killing blow', function () {
    // Player 2 is the Revenant here, so it answers an Energy Strike
    $m = ghostTable(['energy-strike', 'energy-strike'], 'warden', 'revenant');
    $m->players[2]->health = 3;
    $m->playCard(1, 1, new CardTarget(2));
    $m->react(2, GameMatch::SIGNATURE_REACTION);
    if ($m->pending !== null) {
        $m->passReaction(2);
    }
    expect($m->players[2]->health)->toBe(1)->and($m->players[2]->isAlive())->toBeTrue();

    // at full strength nothing changes: Last Stand only matters when a card would defeat you
    $n = ghostTable(['energy-strike'], 'warden', 'revenant');
    $hp = $n->players[2]->health;
    $n->playCard(1, 1, new CardTarget(2));
    $n->react(2, GameMatch::SIGNATURE_REACTION);
    if ($n->pending !== null) {
        $n->passReaction(2);
    }
    expect($n->players[2]->health)->toBe($hp - 3);
});

it('recalls the card that was discarded before Recall, not Recall itself', function () {
    $m = ghostTable(['plan-ahead', 'recall'], 'warden', 'warden');
    $m->playCard(1, 1);   // Plan Ahead goes to the discard pile
    $before = count($m->players[1]->deck->hand);
    $events = $m->playCard(1, 2);
    $deck = $m->players[1]->deck;
    expect($deck->hand)->toContain(1)->and($deck->discard)->toBe([2])->and(count($deck->hand))->toBe($before)
        ->and(collect($events)->firstWhere('type', 'cards_recalled')->data['cards'])->toBe(['plan-ahead']);
});

it('does nothing quietly when there is nothing to recall', function () {
    $m = ghostTable(['recall'], 'warden', 'warden');
    $events = $m->playCard(1, 1);
    expect(collect($events)->pluck('type')->contains('cards_recalled'))->toBeFalse()->and($m->players[1]->deck->hand)->toBe([]);
});

it('Rewind shuffles the discard pile into the draw pile and draws 2', function () {
    $m = ghostTable(['plan-ahead', 'plan-ahead', 'rewind'], 'warden', 'warden');
    $m->playCard(1, 1);
    $m->playCard(1, 2);
    $deck = $m->players[1]->deck;
    $handBefore = count($deck->hand) - 1;   // minus Rewind itself
    $m->playCard(1, 3);
    expect($deck->discard)->toBe([3])->and(count($deck->draw) + count($deck->hand))->toBe($deck->total() - 1)->and(count($deck->hand))->toBe($handBefore + 2);
});

it('Foresight shows the top cards to its owner, and drawing uses the view up', function () {
    $m = ghostTable(['foresight'], 'warden', 'warden');
    $m->playCard(1, 1);
    $p = $m->players[1];
    expect($p->peek)->toBe(2);
    $m->drawCards(1, 1);
    expect($p->peek)->toBe(1);
    $m->drawCards(1, 5);
    expect($p->peek)->toBe(0);
});

it('survives a save and reload with its peek intact', function () {
    $m = ghostTable(['foresight'], 'warden', 'warden');
    $m->playCard(1, 1);
    $copy = GameMatch::fromArray($m->toArray(), CardRegistry::default());
    expect($copy->players[1]->peek)->toBe(2);
});
